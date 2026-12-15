<?php

namespace ScoutingMemories\Forms\Forms\Rendering;

use ScoutingMemories\Forms\Compat\Hooks;
use ScoutingMemories\Forms\Forms\Logic\FieldLogic;
use ScoutingMemories\Forms\Forms\Submission\SpamGuard;
use ScoutingMemories\Forms\Models\FormRepository;
use ScoutingMemories\Forms\Support\FormidableSettings;
use ScoutingMemories\Forms\Support\ShortcodeTrust;
use ScoutingMemories\Forms\Ui\ButtonStyle;
use ScoutingMemories\Forms\Ui\ThemeClasses;
use ScoutingMemories\Forms\Views\LegacyClassMap;

/**
 * FormTemplate
 *
 * Assembles a whole form the way Formidable does: the form's before_html (title/description),
 * each field, and the form's submit_html, using the templates stored in the form's options.
 * Messages (success, form-level errors) are shown above the form.
 *
 * Sections (divider ... end_divider) wrap their fields; collapsible ones start closed; repeating
 * ones draw one row per child entry with Formidable's names (item_meta[SECTION][ROW][FIELD]).
 * Page breaks split the form into pages the browser steps through; the server still checks
 * everything on the final submit and reopens the page with the first error. Fields hidden by
 * their logic start hidden; assets/js/forms-front.js applies the same rules as values change.
 *
 * Formidable's class names stay in the markup as bare hooks; the look is Tailwind classes printed
 * beside them (FormidableClasses, ThemeClasses). The plugin loads no stylesheet of its own.
 */
class FormTemplate {

    /** Entry being edited while a form is rendered (0 for a new entry) */
    private static int $entryId = 0;

    private const DEFAULT_BEFORE = '[if form_name]<h3 class="frm_form_title">[form_name]</h3>[/if form_name][if form_description]<div class="frm_description">[form_description]</div>[/if form_description]';
    private const DEFAULT_SUBMIT = '<div class="frm_submit"><button class="frm_button_submit" type="submit">[button_label]</button></div>';

    /**
     * @param array<string, mixed> $form From FormRepository::find()
     * @param array<int, array<string, mixed>> $fields
     * @param array<string, mixed> $state values, errors, message, show_form, form_error
     * @param array<string, bool> $display title, description
     */
    public static function render(array $form, array $fields, array $state, array $display): string {
        $opts = $form['options'];

        $html = sprintf('<div class="%s frm_forms" id="frm_form_%d_container">', ThemeClasses::SCOPE, $form['id']);

        if (!empty($state['message'])) {
            $html .= '<div class="frm_message ' . esc_attr(ThemeClasses::alert('success')) . '" role="status">' . $state['message'] . '</div>';
        }
        if (isset($state['show_form']) && !$state['show_form']) {
            return $html . '</div>';
        }

        if (!empty($state['form_error'])) {
            $html .= '<div class="frm_error_style ' . esc_attr(ThemeClasses::alert('danger')) . '" role="alert">' . esc_html($state['form_error']) . '</div>';
        } elseif (!empty($state['errors'])) {
            $invalid = !empty($opts['invalid_msg']) ? (string) $opts['invalid_msg'] : __('There was a problem with your submission. Errors are marked below.', 'scouting-forms');
            $html .= '<div class="frm_error_style ' . esc_attr(ThemeClasses::alert('danger')) . '" role="alert">' . wp_kses_post($invalid) . '</div>';
        }

        // Current values: what was posted (after a failed submission) or each field's default
        $values = [];
        $byId = [];
        foreach ($fields as $field) {
            $id = (int) $field['id'];
            $byId[$id] = $field;
            $values[$id] = array_key_exists($id, $state['values'] ?? []) ? $state['values'][$id] : DefaultValues::resolve($field);
        }
        // Without Formidable, the theme's field set-up filters run here (defaults, choice labels)
        self::$entryId = (int) ($state['entry_id'] ?? 0);
        [$fields, $values] = Hooks::setupFields($fields, $values, array_fill_keys(array_keys($state['values'] ?? []), true), self::$entryId, [FieldRenderer::class, 'choiceList']);
        foreach ($fields as $field) {
            $byId[(int) $field['id']] = $field;
        }
        $errors = (array) ($state['errors'] ?? []);

        $pages = self::pages($fields);
        $pageHtml = [];
        $errorPage = 0;
        foreach ($pages as $n => $pageFields) {
            $pageHtml[$n] = self::range($pageFields, $values, $byId, $errors);
            if (!$errorPage && $errors && self::rangeHasError($pageFields, $errors)) {
                $errorPage = $n + 1;
            }
        }

        $html .= sprintf(
            '<form enctype="multipart/form-data" method="post" class="frm-show-form sm-form%s" id="form_%s" novalidate data-sm-form="%d" data-sm-ajax="%s"%s>',
            !empty($opts['form_class']) ? ' ' . esc_attr(LegacyClassMap::names((string) $opts['form_class'])) : '',
            esc_attr($form['key']),
            (int) $form['id'],
            esc_url(admin_url('admin-ajax.php')),
            count($pages) > 1 ? ' data-sm-start-page="' . max(1, $errorPage) . '"' : ''
        );
        $html .= '<div class="frm_form_fields"><fieldset class="min-w-0">';
        $html .= self::before($form, $display);
        $html .= '<div class="' . esc_attr(FormidableClasses::names('frm_fields_container')) . '">';

        if (count($pages) > 1) {
            $last = count($pages) - 1;
            foreach ($pageHtml as $n => $content) {
                $html .= '<div class="sm-page" data-sm-page="' . ($n + 1) . '">' . $content;
                if ($n < $last) {
                    $html .= self::pageNav($form, $n, self::breakLabel($fields, $n));
                }
                $html .= '</div>';
            }
        } else {
            $html .= $pageHtml[0] ?? '';
        }

        // Editing an entry: the nonce is tied to that entry, and the button says "Update"
        $editId = (int) ($state['entry_id'] ?? 0);
        $html .= wp_nonce_field($editId ? 'sm_update_entry_' . $editId : 'sm_submit_form_' . $form['id'], '_sm_form_nonce', true, false);
        $html .= sprintf('<input type="hidden" name="sm_form_id" value="%d" />', $form['id']);
        if ($editId) {
            $html .= sprintf('<input type="hidden" name="sm_entry_id" value="%d" />', $editId);
        }
        $html .= SpamGuard::fields((int) $form['id']);
        // Another plugin may add a box of its own above the button, and queue its script here.
        // It is handed the form, its fields and what is being shown (entry_id is set when an
        // entry is being edited). With nothing listening, nothing is added.
        $html .= (string) apply_filters('sm_forms_form_extra_html', '', $form, $fields, $state);
        $html .= self::submit($form, $fields, count($pages) > 1, $editId > 0);
        $html .= '</div></fieldset></div>';
        $html .= self::browserConfig($fields);
        $html .= '</form>';

        if (!empty($opts['after_html'])) {
            // Without the old site's script and style blocks: the plugin does what they did
            $html .= self::settingsHtml(StoredScripts::strip((string) $opts['after_html']));
        }

        wp_enqueue_script('sm-forms-front');
        return $html . '</div>';
    }

    /**
     * Fields in order, drawing sections around the fields they contain.
     *
     * @param array<int, array<string, mixed>> $fields
     * @param array<int, mixed> $values
     * @param array<int, array<string, mixed>> $byId
     * @param array<int|string, string> $errors
     */
    private static function range(array $fields, array $values, array $byId, array $errors): string {
        $html = '';
        $fields = array_values($fields);
        $count = count($fields);
        for ($i = 0; $i < $count; $i++) {
            $field = $fields[$i];
            $id = (int) $field['id'];
            $type = $field['type'];
            if ($type === 'end_divider' || $type === 'break') {
                continue;
            }

            $ctx = ['values' => $values, 'hidden' => !FieldLogic::isShown($field, $values, $byId)];

            if ($type === 'divider') {
                // The section's fields run up to its end_divider
                $end = $i + 1;
                while ($end < $count && $fields[$end]['type'] !== 'end_divider' && $fields[$end]['type'] !== 'divider') {
                    $end++;
                }
                // A section only certain roles may see is left out entirely for others, as in Formidable
                if (!FieldLogic::visibleToUser($field)) {
                    $i = ($end < $count && $fields[$end]['type'] === 'end_divider') ? $end : $end - 1;
                    continue;
                }
                $inner = !empty($field['field_options']['repeat'])
                    ? self::repeater($field, $values[$id] ?? [], $values, $errors)
                    : self::range(array_slice($fields, $i + 1, $end - $i - 1), $values, $byId, $errors);
                if (!empty($field['field_options']['slide'])) {
                    // Closed while it carries data-sm-closed (forms-front.js opens and closes it;
                    // without scripts it shows, see ThemeClasses::SECTION_BODY)
                    $inner = '<div class="' . esc_attr(ThemeClasses::classes('sm-toggle-container', FormidableClasses::names('frm_grid_container'), ThemeClasses::SECTION_BODY)) . '" data-sm-closed>' . $inner . '</div>';
                } elseif (!empty($field['field_options']['repeat'])) {
                    $inner = '<div class="' . esc_attr(FormidableClasses::names('frm_grid_container')) . '">' . $inner . '</div>';
                }
                $ctx['inner'] = $inner;
                $html .= FieldRenderer::render($field, '', '', $ctx);
                $i = ($end < $count && $fields[$end]['type'] === 'end_divider') ? $end : $end - 1;
                continue;
            }

            // A field only certain roles may see is not in the page for others (the server ignores
            // anything sent for it anyway)
            if (!FieldLogic::visibleToUser($field)) {
                continue;
            }
            $html .= FieldRenderer::render($field, $values[$id] ?? '', (string) ($errors[$id] ?? ''), $ctx);
        }
        return $html;
    }

    /**
     * A repeating section: one row per entry of its child form, plus add/remove buttons.
     *
     * @param array<string, mixed> $section The repeating divider
     * @param mixed $posted item_meta[SECTION] as posted: form, row_ids, and one array per row
     * @param array<int, mixed> $parentValues
     * @param array<int|string, string> $errors Row errors keyed "FIELD-SECTION-ROW"
     */
    private static function repeater(array $section, $posted, array $parentValues, array $errors): string {
        $sectionId = (int) $section['id'];
        $childFormId = (int) ($section['field_options']['form_select'] ?? 0);
        $childFields = FormRepository::fields($childFormId);
        $childById = [];
        foreach ($childFields as $child) {
            $childById[(int) $child['id']] = $child;
        }

        $rows = self::repeaterRows($posted);
        if (!$rows) {
            $rows = [0 => []];
        }

        $html = sprintf('<input type="hidden" name="item_meta[%d][form]" value="%d" class="frm_dnc" />', $sectionId, $childFormId);
        $first = true;
        foreach ($rows as $key => $rowValues) {
            $fixed = array_fill_keys(array_keys($rowValues), true);
            foreach ($childFields as $child) {
                if (!array_key_exists((int) $child['id'], $rowValues)) {
                    $rowValues[(int) $child['id']] = DefaultValues::resolve($child);
                }
            }
            [$rowFields, $rowValues] = Hooks::setupFields($childFields, $rowValues, $fixed, self::$entryId, [FieldRenderer::class, 'choiceList']);
            $html .= sprintf(
                '<div id="frm_section_%1$d-%2$s" class="%3$s" data-sm-row="%1$d" data-sm-row-key="%2$s">',
                $sectionId,
                esc_attr((string) $key),
                esc_attr(FormidableClasses::names('frm_repeat_grid frm_repeat_' . $sectionId . ($first ? ' frm_first_repeat' : '') . ' frm_grid_container'))
            );
            $html .= sprintf('<input type="hidden" name="item_meta[%d][row_ids][]" value="%s" />', $sectionId, esc_attr((string) $key));
            foreach ($rowFields as $child) {
                if (!FieldLogic::visibleToUser($child)) {
                    continue;
                }
                $childId = (int) $child['id'];
                $containerId = $childId . '-' . $sectionId . '-' . $key;
                $html .= FieldRenderer::render($child, $rowValues[$childId] ?? '', (string) ($errors[$containerId] ?? ''), [
                    'name' => sprintf('item_meta[%d][%s][%d]', $sectionId, $key, $childId),
                    'key' => $child['key'] . '-' . $key,
                    'id' => $containerId,
                    'class' => 'frm_field_' . $childId . '_container',
                    'values' => $rowValues,
                    'hidden' => !FieldLogic::isShown($child, $rowValues, $childById),
                ]);
            }
            $html .= self::repeatButtons($section, (string) $key);
            $html .= '</div>';
            $first = false;
        }
        return $html;
    }

    /**
     * Rows of a repeating section from its posted (or loaded) value.
     *
     * @param mixed $posted
     * @return array<string, array<int, mixed>> row key => field ID => value
     */
    public static function repeaterRows($posted): array {
        if (!is_array($posted)) {
            return [];
        }
        $keys = isset($posted['row_ids']) && is_array($posted['row_ids']) ? $posted['row_ids'] : array_keys($posted);
        $rows = [];
        foreach ($keys as $key) {
            $key = (string) $key;
            if ($key === 'form' || $key === 'row_ids' || !preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                continue;
            }
            $row = isset($posted[$key]) && is_array($posted[$key]) ? $posted[$key] : [];
            $clean = [];
            foreach ($row as $fieldId => $value) {
                if (is_numeric($fieldId) && (int) $fieldId > 0) {
                    $clean[(int) $fieldId] = $value;
                }
            }
            $rows[$key] = $clean;
        }
        return $rows;
    }

    /**
     * The add/remove row buttons. Their labels and look (icon, text or both) are set on the
     * section's closing field, as in Formidable (e.g. "Add Council" / "Remove Council").
     *
     * @param array<string, mixed> $section
     */
    private static function repeatButtons(array $section, string $key): string {
        $sectionId = (int) $section['id'];
        $end = self::sectionEnd($section);
        $format = (string) ($end['field_options']['format'] ?? 'icon');
        $addLabel = trim((string) ($end['field_options']['add_label'] ?? ''));
        $removeLabel = trim((string) ($end['field_options']['remove_label'] ?? ''));
        $addIcon = '<svg viewBox="0 0 20 20" width="1em" height="1em" aria-hidden="true" class="frmsvg frm-svg-icon inline fill-current"><path d="M11 5H9v4H5v2h4v4h2v-4h4V9h-4V5zm-1-5a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16z"></path></svg>';
        $removeIcon = '<svg viewBox="0 0 20 20" width="1em" height="1em" aria-hidden="true" class="frmsvg frm-svg-icon inline fill-current"><path d="M5 9v2h10V9H5zm5-9a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16z"></path></svg>';
        $content = static function (string $icon, string $label) use ($format): string {
            if ($label === '' || $format === 'icon') {
                return $icon;
            }
            return ($format === 'text' ? '' : $icon . ' ') . '<span>' . esc_html($label) . '</span>';
        };
        return sprintf(
            '<div class="%7$s">'
            . '<button type="button" class="sm-add-row frm_button %8$s" data-parent="%1$d" title="%3$s" aria-label="%3$s">%5$s</button>'
            . '<button type="button" class="sm-remove-row frm_button %8$s" data-parent="%1$d" data-key="%2$s" title="%4$s" aria-label="%4$s">%6$s</button>'
            . '</div>',
            $sectionId,
            esc_attr($key),
            esc_attr($addLabel !== '' ? $addLabel : __('Add another row', 'scouting-forms')),
            esc_attr($removeLabel !== '' ? $removeLabel : __('Remove this row', 'scouting-forms')),
            $content($addIcon, $addLabel),
            $content($removeIcon, $removeLabel),
            esc_attr(FormidableClasses::names('frm_form_field frm_hidden_container frm_repeat_buttons')),
            esc_attr(ThemeClasses::ICON_BUTTON)
        );
    }

    /**
     * The closing field (end_divider) of a section: the first one after it in its form.
     *
     * @param array<string, mixed> $section
     * @return array<string, mixed>|null
     */
    private static function sectionEnd(array $section): ?array {
        $after = false;
        foreach (FormRepository::fields((int) $section['form_id']) as $field) {
            if ((int) $field['id'] === (int) $section['id']) {
                $after = true;
            } elseif ($after && $field['type'] === 'end_divider') {
                return $field;
            }
        }
        return null;
    }

    /**
     * Fields split at page breaks.
     *
     * @param array<int, array<string, mixed>> $fields
     * @return array<int, array<int, array<string, mixed>>>
     */
    private static function pages(array $fields): array {
        $pages = [[]];
        foreach ($fields as $field) {
            if ($field['type'] === 'break') {
                $pages[] = [];
                continue;
            }
            $pages[count($pages) - 1][] = $field;
        }
        return $pages;
    }

    /**
     * The label of the page break that ends page $n ("Next").
     *
     * @param array<int, array<string, mixed>> $fields
     */
    private static function breakLabel(array $fields, int $n): string {
        $seen = 0;
        foreach ($fields as $field) {
            if ($field['type'] === 'break') {
                if ($seen === $n) {
                    return $field['name'] !== '' ? $field['name'] : __('Next', 'scouting-forms');
                }
                $seen++;
            }
        }
        return __('Next', 'scouting-forms');
    }

    private static function pageNav(array $form, int $n, string $nextLabel): string {
        $prev = !empty($form['options']['prev_value']) ? (string) $form['options']['prev_value'] : __('Previous', 'scouting-forms');
        $html = '<div class="frm_submit sm-page-nav ' . esc_attr(ThemeClasses::PAGE_NAV) . '">';
        if ($n > 0) {
            $html .= '<button type="button" class="frm_prev_page ' . esc_attr(ThemeClasses::button('secondary')) . '" data-sm-prev>' . esc_html($prev) . '</button> ';
        }
        $html .= '<button type="button" ' . ButtonStyle::attributes('frm_next_page', $form['options']['custom_style'] ?? 1) . ' data-sm-next>' . esc_html($nextLabel) . '</button>';
        return $html . '</div>';
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     * @param array<int|string, string> $errors
     */
    private static function rangeHasError(array $fields, array $errors): bool {
        foreach ($fields as $field) {
            $id = (int) $field['id'];
            if (isset($errors[$id])) {
                return true;
            }
            foreach (array_keys($errors) as $key) {
                if (is_string($key) && preg_match('/^\d+-' . $id . '-/', $key)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Field rules for forms-front.js, as JSON inside the form.
     *
     * @param array<int, array<string, mixed>> $fields
     */
    private static function browserConfig(array $fields): string {
        $all = $fields;
        foreach ($fields as $field) {
            if ($field['type'] === 'divider' && !empty($field['field_options']['repeat'])) {
                $all = array_merge($all, FormRepository::fields((int) ($field['field_options']['form_select'] ?? 0)));
            }
        }
        $config = [
            'fields' => FieldLogic::rulesForBrowser($all),
            // forms-front.js has no class names of its own: what it builds is dressed from here
            'classes' => ThemeClasses::forBrowser(),
            'text' => [
                'loading' => __('Loading…', 'scouting-forms'),
                'search' => __('Type to search', 'scouting-forms'),
                'noResults' => __('No matches', 'scouting-forms'),
                'remove' => __('Remove', 'scouting-forms'),
                'blank' => __('cannot be blank.', 'scouting-forms'),
            ],
        ];
        return '<script type="application/json" class="sm-form-config">' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }

    /**
     * @param array<string, bool> $display
     */
    private static function before(array $form, array $display): string {
        $template = FormidableClasses::formHead(LegacyClassMap::html(!empty($form['options']['before_html']) ? StoredScripts::strip((string) $form['options']['before_html']) : self::DEFAULT_BEFORE));
        $showName = !empty($display['title']) && $form['name'] !== '';
        $showDesc = !empty($display['description']) && trim($form['description']) !== '';

        foreach (['form_name' => $showName, 'form_description' => $showDesc] as $name => $keep) {
            $template = preg_replace('/\[if ' . $name . '\](.*?)\[\/if ' . $name . '\]/s', $keep ? '$1' : '', $template);
        }

        // [form_name] outside the [if form_name] block (the screen-reader legend) always shows
        return strtr($template, [
            '[form_name]' => esc_html($form['name']),
            '[form_description]' => $showDesc ? self::settingsHtml((string) $form['description']) : '',
            '[form_key]' => esc_attr($form['key']),
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     */
    private static function submit(array $form, array $fields, bool $paged = false, bool $editing = false): string {
        $opts = $form['options'];
        $label = !empty($opts['submit_value']) ? (string) $opts['submit_value'] : '';
        foreach ($fields as $field) {
            if ($field['type'] === 'submit' && $field['name'] !== '') {
                $label = $field['name'];
            }
        }
        if ($editing) {
            $label = !empty($opts['edit_value']) ? (string) $opts['edit_value'] : (string) FormidableSettings::pro('update_value', __('Update', 'scouting-forms'));
        }
        if ($label === '') {
            $label = __('Submit', 'scouting-forms');
        }

        $template = FormidableClasses::html(LegacyClassMap::html(!empty($opts['submit_html']) ? (string) $opts['submit_html'] : self::DEFAULT_SUBMIT));
        // Drafts are not used on the site; on paged forms the Previous button is drawn here
        $template = preg_replace('/\[if save_draft\].*?\[\/if save_draft\]/s', '', $template);
        $prev = '';
        if ($paged) {
            $prevLabel = !empty($opts['prev_value']) ? (string) $opts['prev_value'] : __('Previous', 'scouting-forms');
            $prev = '<button type="button" class="frm_prev_page ' . esc_attr(ThemeClasses::button('secondary')) . '" data-sm-prev>' . esc_html($prevLabel) . '</button> ';
        }
        $template = preg_replace('/\[if back_button\].*?\[\/if back_button\]/s', $prev, $template);
        $template = strtr($template, [
            '[button_label]' => esc_html($label),
            '[button_action]' => '',
            '[back_hook]' => '',
            '[back_label]' => '',
            '[draft_hook]' => '',
            '[draft_label]' => '',
            '[form_key]' => esc_attr($form['key']),
        ]);
        // A submit button the stored template marks "hidden" (the theme presses it from its own
        // button) must stay hidden once it is dressed as a button
        $template = preg_replace_callback(
            '/class="frm_button_submit[^"]*(?<![\w-])hidden(?![\w-])/',
            static fn(array $m): string => $m[0] . ' ' . ThemeClasses::HIDDEN,
            $template,
            1
        );
        // Formidable's button class (a bare hook) plus the site's button, coloured per ButtonStyle
        $button = 'class="frm_button_submit ' . esc_attr(ButtonStyle::classes($opts['custom_style'] ?? 1));
        $template = preg_replace_callback('/class="frm_button_submit/', static fn() => $button, $template, 1);
        if ($paged) {
            // Only the last page shows the submit button (forms-front.js)
            $template = preg_replace('/class="frm_submit/', 'data-sm-final class="frm_submit', $template, 1);
        }

        return preg_replace('/\[(?:if [a-z_]+|\/if [a-z_]+)\]/', '', $template);
    }

    /**
     * HTML from the form's settings (description, text after the form, HTML fields) as it was
     * saved: like post content, it is filtered when someone without unfiltered_html saves it (the
     * form builder does this; so did Formidable), so scripts administrators added keep working.
     * Its shortcodes run as administrators' settings (a form or modal placed there keeps its inputs).
     */
    public static function settingsHtml(string $html): string {
        if ($html === '') {
            return '';
        }
        // Bootstrap names typed into the setting are swapped before its shortcodes draw their own markup
        $html = LegacyClassMap::html($html);
        return ShortcodeTrust::trusted(static fn() => do_shortcode($html));
    }
}

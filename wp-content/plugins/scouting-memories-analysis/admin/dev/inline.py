"""Puts dev/look.html, its style sheets and dev/dist/look.js into ONE file, dev/dist/look-inline.html.

For a preview pane that shows a single file only. Run from the admin folder, after "npm run look":
    python dev/inline.py
    python dev/inline.py discovery     the look with Discovery switched on  (look-inline-discovery.html)
    python dev/inline.py readonly      the look of a person who may not decide  (look-inline-readonly.html)
"""
import io
import os
import re
import sys

looks = [word for word in sys.argv[1:] if word in ('discovery', 'readonly')]
target = 'dev/dist/look-inline' + ''.join('-' + word for word in looks) + '.html'

html = io.open('dev/look.html', encoding='utf-8').read()


def style(match):
    path = os.path.normpath(os.path.join('dev', match.group(1)))
    small = path.replace('.css', '.min.css')
    return '<style>' + io.open(small if os.path.exists(small) else path, encoding='utf-8').read() + '</style>'


html = re.sub(r'<link rel="stylesheet" href="([^"]+)" />', style, html)
script = io.open('dev/dist/look.js', encoding='utf-8').read().replace('</script>', r'<\/script>')
html = html.replace('<script src="./dist/look.js"></script>', '<script>' + script + '</script>')
html = html.replace('<html lang="en">', '<html lang="en" data-look="' + ' '.join(looks) + '">')
io.open(target, 'w', encoding='utf-8').write(html)
print(target, len(html), 'characters')

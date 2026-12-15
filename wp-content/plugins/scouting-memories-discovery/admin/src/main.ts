import { createApp } from 'vue';
import TreeApp from './TreeApp.vue';
import type { TreeData } from './types';
import './style.css';

// The Collection Tree page prints its data as window.smdTree and an empty #smd-tree-app.
const data = (window as unknown as { smdTree?: TreeData }).smdTree;
const place = document.getElementById('smd-tree-app');

if (data && place) {
  createApp(TreeApp, { data }).mount(place);
}

import { createApp } from 'vue';
import App from './App.vue';
import './style.css';

const mount = document.getElementById('smt-app');
if (mount) {
  createApp(App, { screen: mount.dataset.screen ?? 'review' }).mount(mount);
}

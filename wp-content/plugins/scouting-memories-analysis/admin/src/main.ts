import { createApp } from 'vue';
import App from './App.vue';
import './styles.css';

const frame = document.getElementById('sma-laboratory');
if (frame) {
	createApp(App).mount(frame);
}

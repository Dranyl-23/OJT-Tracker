import './assets/css/app.css';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from '@/App.vue';
import router from '@/router';
import { installErrorMonitor } from '@/services/errorMonitor';
import { registerServiceWorker } from '@/services/pwa';

const app = createApp(App);

app.use(createPinia());
app.use(router);
installErrorMonitor(app);
registerServiceWorker();

app.mount('#app');

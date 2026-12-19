import './assets/css/app.css';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from '@/App.vue';
import router from '@/router';
import { installErrorMonitor } from '@/services/errorMonitor';

const app = createApp(App);

app.use(createPinia());
app.use(router);
installErrorMonitor(app);

app.mount('#app');

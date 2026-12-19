import { createSSRApp } from "vue";
import { createPinia } from "pinia";
import App from "./App.vue";
import { registerUserSession } from './api/http'
import { useAuthStore } from './stores/auth'

export function createApp() {
  const app = createSSRApp(App);
  const pinia = createPinia()
  app.use(pinia)
  registerUserSession(useAuthStore(pinia))
  return {
    app,
  };
}

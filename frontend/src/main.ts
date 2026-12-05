import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import './style.css'

const app = createApp(App)

app.use(createPinia())
app.use(router)

console.log(
  '%cBiblioUMAG%c desarrollado por Ignacio Contreras Norambuena · github.com/Dysnomia9',
  'color:#3B28A3;font-weight:bold;font-size:14px',
  'color:gray'
)

app.mount('#app')

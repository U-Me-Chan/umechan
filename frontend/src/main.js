import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import Buefy from 'buefy'

import 'buefy/dist/css/buefy.css'
import '@mdi/font/css/materialdesignicons.min.css'
import './styles/theme.css'

import App from './pages/App.vue'
import { initTheme } from './stores/theme'

const routes = [
  {
    path: '/',
    component: () => import('./pages/TOS.vue')
  },
  {
    path: '/thread/:id',
    component: () => import('./pages/Thread.vue')
  },
  {
    path: '/thread/:id/player',
    component: () => import('./components/MediaPlayer.vue')
  },
  {
    path: '/board/:tag',
    component: () => import('./pages/Board.vue')
  },
  {
    path: '/admin/files',
    name: 'FilesPage',
    component: () => import('./pages/Files.vue')
  },
  {
    path: '/admin/files/:page',
    name: 'FilesConcretePage',
    component: () => import('./pages/Files.vue')
  },
  {
    path: '/login',
    name: 'LoginPage',
    component: () => import('./pages/AdminCredentials.vue')
  },
  {
    // эквивалент vue-router 3 `path: '*'`
    path: '/:pathMatch(.*)*',
    component: () => import('./pages/NotFound.vue')
  }
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes
})

initTheme()

const app = createApp(App)

app.use(Buefy)
app.use(router)

app.mount('#app')

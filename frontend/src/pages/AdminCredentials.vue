<template>
  <div class="login">
    <b-field label="admin_key">
      <b-input v-model="key" />
    </b-field>

    <div class="buttons">
      <b-button type="is-primary" @click="login"> login </b-button>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import { setAdminKey, getAdminKey } from '../stores/admin_key'

const router = useRouter()

const key = ref('')

const login = () => {
  router.push('/admin/files')
}

// сохраняем ключ по мере ввода (как в оригинале: updated → set)
watch(key, (value) => {
  setAdminKey(value)
})

// подставляем уже сохранённый ключ (как в оригинале: created → get)
onMounted(() => {
  key.value = getAdminKey() ?? ''
})
</script>

<style scoped>
.login {
  padding: 20px 10px;
  overflow-wrap: anywhere;
}

.login .buttons {
  margin-top: 12px;
}
</style>

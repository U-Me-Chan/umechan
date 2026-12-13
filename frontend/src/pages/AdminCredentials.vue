<template>
  <div class="admin-credentials card">
    <p class="y2k-terminal admin-hint">&gt; secret_key:</p>
    <b-input placeholder="Секрет владельца" v-model="key" />
  </div>
</template>

<script>
import adminKeyStorage from '../stores/admin_key'

export default {
  name: 'AdminCredentials',
  data: function () {
    return {
      key: ''
    }
  },
  updated: function () {
    adminKeyStorage.set(this.key)
  },
  created: function () {
    this.key = adminKeyStorage.get()
  }
}
</script>

<style scoped>
.admin-credentials {
  max-width: 400px;
  margin: 40px auto;
  padding: 24px;
  background-color: var(--color-surface-secondary);
  border: 2px solid var(--color-tos-card-border);
}

.admin-hint {
  margin-bottom: 10px;
  font-size: 13px;
}
</style>

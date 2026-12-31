<template>
  <div class="not-found">
    <h1 class="y2k-heading">404 💫</h1>
    <p class="y2k-terminal">
      страница не найдена :( <br />
      возможно, тред уже сгорел...
    </p>
    <center>
      <router-link to="/">
        <b-button type="is-text">на главную ♡</b-button>
      </router-link>
    </center>
  </div>
</template>

<script setup>
// статическая страница, логика не требуется
</script>

<style scoped>
.not-found {
  text-align: center;
  padding: 40px 10px;
  overflow-wrap: anywhere;
}

.not-found h1 {
  font-size: clamp(56px, 12vw, 110px);
  margin: 10px;
  transform: rotate(-2deg);
}
</style>

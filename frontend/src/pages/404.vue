<template>
  <div class="not-found">
    <h1 class="y2k-heading not-found-code">
      <span class="spark" aria-hidden="true">✦</span>
      404
      <span class="spark" aria-hidden="true">✦</span>
    </h1>
    <p class="y2k-terminal">// здесь ничего нет_</p>
  </div>
</template>

<style scoped>
.not-found {
    text-align: center;
}

.not-found-code {
    font-size: clamp(64px, 15vh, 140px);
    margin-top: 20vh;
    transform: rotate(-2deg);
}

.spark {
    font-size: 0.4em;
    vertical-align: super;
}

.not-found p {
    margin-bottom: 40vh;
}
</style>
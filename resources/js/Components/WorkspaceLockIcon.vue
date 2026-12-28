<template>
  <span class="workspace-lock" aria-hidden="true">
    <span class="workspace-lock__shackle"></span>
    <span class="workspace-lock__body"></span>
  </span>
</template>

<style scoped>
.workspace-lock {
  position: relative;
  display: inline-block;
  width: 1em;
  height: 1em;
  flex: none;
}

.workspace-lock__shackle {
  position: absolute;
  inset: .05em .26em auto;
  height: .49em;
  border: .085em solid var(--workspace-lock-color, currentColor);
  border-bottom: 0;
  border-radius: 1em 1em 0 0;
  transform: translateY(var(--shackle-lift, 0px)) rotate(var(--shackle-turn, 0deg));
  transform-origin: right bottom;
  transition: transform 260ms var(--ease-smooth, ease-out);
}

.workspace-lock__body {
  position: absolute;
  inset: .41em .1em .05em;
  border: .085em solid var(--workspace-lock-color, currentColor);
  border-radius: .16em;
}

.workspace-lock__body::after {
  position: absolute;
  inset: 50% auto auto 50%;
  width: .09em;
  height: .16em;
  border-radius: 1em;
  background: var(--workspace-lock-color, currentColor);
  content: '';
  transform: translate(-50%, -50%);
}

@media (prefers-reduced-motion: reduce) {
  .workspace-lock__shackle { transform: none; transition: none; }
}
</style>

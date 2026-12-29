<template>
  <svg class="gooey-popup__filter" width="0" height="0" aria-hidden="true" focusable="false">
    <defs>
      <filter :id="filterId" x="-15%" y="-15%" width="130%" height="130%" color-interpolation-filters="sRGB">
        <feGaussianBlur in="SourceGraphic" stdDeviation="5" />
        <feColorMatrix type="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 20 -8" />
      </filter>
    </defs>
  </svg>
  <div class="gooey-popup__shapes" :style="{ filter: `url(#${filterId})` }" aria-hidden="true">
    <span class="gooey-popup__shape gooey-popup__shape--panel"></span>
    <span class="gooey-popup__shape gooey-popup__shape--launcher"></span>
    <span class="gooey-popup__shape gooey-popup__shape--drop"></span>
    <span class="gooey-popup__shape gooey-popup__shape--drop gooey-popup__shape--small"></span>
  </div>
</template>

<script setup>
import { useId } from 'vue'

const filterId = `${useId()}-gooey`
</script>

<style>
.gooey-popup {
  --gooey-panel-offset: calc(var(--gooey-launcher-size) + var(--gooey-gap));
  pointer-events: none;
}

.gooey-popup__filter,
.gooey-popup__shapes { position: absolute; pointer-events: none; }

.gooey-popup__shapes { display: none; inset: 0; }

.gooey-popup__launcher {
  position: relative;
  z-index: 1;
  pointer-events: auto;
}

.gooey-popup__panel {
  position: relative;
  visibility: hidden;
}

.gooey-popup.is-open .gooey-popup__panel { pointer-events: auto; visibility: visible; }

.gooey-popup__mark { display: grid; place-items: center; }
.gooey-popup__mark > * { grid-area: 1 / 1; }
.gooey-popup__mark--open,
.gooey-popup.is-open .gooey-popup__mark--closed { opacity: 0; }
.gooey-popup.is-open .gooey-popup__mark--open { opacity: 1; }

@media (prefers-reduced-motion: no-preference) {
  .gooey-popup {
    --gooey-duration: 440ms;
    --gooey-translation: calc(var(--gooey-gap) + var(--gooey-launcher-size) / 2);
    --gooey-transform: translateY(var(--gooey-translation)) scale(.01);
  }

  .gooey-popup.is-open { --gooey-transform: translateY(0) scale(1); }

  .gooey-popup__shapes {
    display: block;
    visibility: hidden;
    transition: visibility 0s var(--gooey-duration);
  }

  .gooey-popup.is-open .gooey-popup__shapes { visibility: visible; transition-delay: 0s; }

  .gooey-popup__shape { position: absolute; background: var(--gooey-surface); }

  .gooey-popup__shape--panel {
    inset: 0 0 var(--gooey-panel-offset);
    border-radius: var(--gooey-radius);
    transition: transform var(--gooey-duration) var(--ease-smooth);
  }

  .gooey-popup__shape--panel,
  .gooey-popup__panel {
    transform: var(--gooey-transform);
    transform-origin: calc(100% - var(--gooey-launcher-size) / 2) bottom;
  }

  .gooey-popup__panel {
    transition: transform var(--gooey-duration) var(--ease-smooth), visibility 0s var(--gooey-duration);
  }

  .gooey-popup.is-open .gooey-popup__panel { transition-delay: 0s; }

  .gooey-popup__content { opacity: 0; transition: opacity 140ms ease; }

  .gooey-popup.is-open .gooey-popup__content {
    opacity: 1;
    transition-delay: calc(var(--gooey-duration) / 3);
  }

  .gooey-popup.is-open .gooey-popup__content:focus-within { transition: none; }

  .gooey-popup__shape--launcher,
  .gooey-popup__shape--drop { aspect-ratio: 1; border-radius: 50%; }

  .gooey-popup__shape--launcher { right: 0; bottom: 0; width: var(--gooey-launcher-size); }

  .gooey-popup__shape--drop {
    --drop-size: 1.85rem;
    --drop-delay: 30ms;
    --drop-travel: calc(0px - var(--gooey-panel-offset) - .15rem);
    right: calc((var(--gooey-launcher-size) - var(--drop-size)) / 2);
    bottom: calc((var(--gooey-launcher-size) - var(--drop-size)) / 2);
    width: var(--drop-size);
    transition: transform calc(var(--gooey-duration) - var(--drop-delay)) var(--ease-smooth) var(--drop-delay);
  }

  .gooey-popup__shape--small {
    --drop-size: 1.3rem;
    --drop-delay: 95ms;
    --drop-travel: calc(.35rem - var(--gooey-panel-offset));
  }

  .gooey-popup.is-open .gooey-popup__shape--drop { transform: translateY(var(--drop-travel)); }

  .gooey-popup__mark > * { transition: opacity 180ms ease, transform 240ms var(--ease-smooth); }
  .gooey-popup__mark--open { transform: scale(.75) rotate(-35deg); }
  .gooey-popup.is-open .gooey-popup__mark--open { transform: none; }
  .gooey-popup.is-open .gooey-popup__mark--closed { transform: scale(.75) rotate(35deg); }
}

html[data-reduced-motion] .gooey-popup__shapes { display: none; }
</style>

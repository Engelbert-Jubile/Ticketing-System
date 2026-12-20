// vite.config.js
import { createHash } from 'node:crypto';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

const assetIntegrity = {
  name: 'asset-integrity-manifest',
  apply: 'build',
  generateBundle: {
    order: 'post',
    handler(_options, bundle) {
      const manifestAsset = bundle['manifest.json'];
      if (!manifestAsset) return;

      const manifest = JSON.parse(manifestAsset.source.toString());
      for (const entry of Object.values(manifest)) {
        if (!/\.(?:m?js|css)$/.test(entry.file)) continue;

        const asset = bundle[entry.file];
        if (!asset) this.error(`Asset missing from Vite output: ${entry.file}`);

        const contents = asset.type === 'chunk' ? asset.code : asset.source;
        entry.integrity = `sha384-${createHash('sha384').update(contents).digest('base64')}`;
      }
      manifestAsset.source = JSON.stringify(manifest, null, 2);
    },
  },
};

export default defineConfig({
  resolve: {
    alias: {
      'ziggy-js/dist/vue.m': 'ziggy-js',
    },
  },
  plugins: [
    vue(),
    laravel({
      input: [
        'resources/css/app.css',
        'resources/css/animations.css',
        'resources/css/public.css',
        'resources/js/app.js',
        'resources/js/smooth-scroll.js',
        'resources/js/action-feedback.js',
        'resources/js/dashboard.js',
        'resources/js/legacy-entry.js',
      ],
      refresh: true
    }),
    assetIntegrity,
  ]
});

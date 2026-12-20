const config = require('flarum-webpack-config');

const NS = 'ernestdefoe-dossier';

/*
 * Lazy chunks need ids no other extension can have: Flarum finds a chunk's URL
 * by its id alone and every extension's chunks share one loading global, so
 * webpack's default 3-digit ids collide across extensions. Copied from
 * onair-plus (see the ship-check skill, Lean).
 */
class NamespacedChunkIds {
  apply(compiler) {
    compiler.hooks.compilation.tap('NamespacedChunkIds', (compilation) => {
      compilation.hooks.chunkIds.tap('NamespacedChunkIds', (chunks) => {
        for (const chunk of chunks) {
          if (chunk.id === null) {
            chunk.id = `${NS}:${chunk.name || chunk.debugId}`;
            chunk.ids = [chunk.id];
          }
        }
      });
    });
  }
}

/*
 * flarum-webpack-config (3.1.0 and 3.1.1) points webpack's script loader at
 * flarum.reg.loadChunk by adding code to the runtime's requireEnsure, which
 * webpack 5 runs on EVERY chunk load. Each load wraps the loader once more, so
 * the second lazy chunk (the editor's forum/modals after the page) goes
 * through loadChunk twice: the inner call gets the already-revisioned url
 * ("modals.<hash>.js"), Flarum 2.1 reads "<hash>" as part of the chunk's name,
 * finds no revision and fails it as missing without requesting it. Wrapping
 * only once keeps every chunk on a single loadChunk.
 */
class LoadChunkOnce {
  apply(compiler) {
    compiler.hooks.compilation.tap('LoadChunkOnce', (compilation) => {
      compilation.mainTemplate.hooks.requireEnsure.tap('LoadChunkOnce', (source) =>
        source.replace(
          /\nconst originalLoadChunk = __webpack_require__\.l;\n__webpack_require__\.l = ([^\n]*);/,
          '\nif (!__webpack_require__.l.flarumLoadChunk) {' +
            '\n  const originalLoadChunk = __webpack_require__.l;' +
            '\n  __webpack_require__.l = Object.assign($1, { flarumLoadChunk: true });' +
            '\n}'
        )
      );
    });
  }
}

module.exports = (...args) => {
  let base = config();
  if (typeof base === 'function') base = base(...args);

  // No shared chunks: each page carries the modals and styles it uses, so
  // every chunk lives in dist/forum (where Flarum serves them) and a page is
  // one request.
  const split = base.optimization?.splitChunks || {};
  base.optimization = {
    ...base.optimization,
    chunkIds: false,
    splitChunks: { ...split, cacheGroups: { ...(split.cacheGroups || {}), default: false } },
  };
  base.output = { ...base.output, chunkLoadingGlobal: 'webpackChunk_ernestdefoe_dossier' };
  // After flarum-webpack-config's own plugins: its requireEnsure code is there to rewrite.
  base.plugins = [...(base.plugins || []), new NamespacedChunkIds(), new LoadChunkOnce()];

  return base;
};

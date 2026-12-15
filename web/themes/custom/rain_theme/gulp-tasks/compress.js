/*eslint strict: ["error", "global"]*/
'use strict';

// Include gulp
const { src, dest } = require('gulp');

// Include Our Plugins
const { readFileSync } = require('fs');
const { pathToFileURL } = require('url');
const { Transform } = require('stream');
const rename = require('gulp-rename');
const { optimize: optimizeSvg } = require('svgo');

let pngOptimizerPromise;

function getPngOptimizer() {
  if (!pngOptimizerPromise) {
    pngOptimizerPromise = (async function() {
      const { init, optimize, setCodecAssets } = await import('@dusrel/image-oxipng');
      const jsPath = require.resolve('@dusrel/image-oxipng/codec/oxipng.js');
      const wasmPath = require.resolve('@dusrel/image-oxipng/codec/oxipng.wasm');

      setCodecAssets({
        jsUrl: pathToFileURL(jsPath).href,
        wasmUrl: `data:application/wasm;base64,${readFileSync(wasmPath).toString('base64')}`
      });
      await init();
      return optimize;
    })();
  }

  return pngOptimizerPromise;
}

function normalizeSvgNumericReferences(source) {
  return source.replace(
    /<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>|<\?[\s\S]*?\?>|&#(?:x([0-9a-f]+)|([0-9]+));/gi,
    (token, hex, decimal) => {
      if (
        token.startsWith('<!--') ||
        token.startsWith('<![CDATA[') ||
        token.startsWith('<?')
      ) {
        return token;
      }

      const codePoint = Number.parseInt(hex || decimal, hex ? 16 : 10);
      const isXmlCharacter =
        codePoint === 0x9 ||
        codePoint === 0xa ||
        codePoint === 0xd ||
        (codePoint >= 0x20 && codePoint <= 0xd7ff) ||
        (codePoint >= 0xe000 && codePoint <= 0xfffd) ||
        (codePoint >= 0x10000 && codePoint <= 0x10ffff);

      if (!isXmlCharacter) {
        throw new Error(`Invalid XML character reference: ${token}`);
      }
      if (codePoint === 0x9 || codePoint === 0xa || codePoint === 0xd) {
        return token;
      }

      const entities = {
        0x22: '&quot;',
        0x26: '&amp;',
        0x27: '&apos;',
        0x3c: '&lt;',
        0x3e: '&gt;'
      };

      return entities[codePoint] || String.fromCodePoint(codePoint);
    }
  );
}

async function optimizeAsset(file) {
  const extension = file.extname.toLowerCase();

  if (extension === '.svg') {
    const source = file.contents.toString();
    const fontNormalizedSource = /<font(?:\s|>)/i.test(source)
      ? normalizeSvgNumericReferences(source)
      : source;
    const svgRoot = fontNormalizedSource.match(/<svg\b[^>]*>/i);
    const normalizedSource = svgRoot
      ? fontNormalizedSource.replace(
          svgRoot[0],
          svgRoot[0].replace(/\bviewbox(?=\s*=)/i, 'viewBox')
        )
      : fontNormalizedSource;
    const result = optimizeSvg(normalizedSource, {
      path: file.path,
      multipass: true,
      // SVGO 4's preset-default excludes removeViewBox.
      plugins: ['preset-default']
    });

    const optimized = Buffer.from(result.data);
    return optimized.length < file.contents.length ? optimized : file.contents;
  }

  if (extension === '.png') {
    const optimizePng = await getPngOptimizer();
    const optimized = Buffer.from(
      await optimizePng(file.contents, {
        level: 5,
        strip: 'none',
        interlace: 'keep'
      })
    );
    return optimized.length < file.contents.length ? optimized : file.contents;
  }

  if (extension === '.jpg') {
    return file.contents;
  }

  throw new Error(`Unsupported image format: ${file.path}`);
}

// Export our tasks.
module.exports = {
  // Optimize image assets before writing them to the build output.
  optimizeAssets: function() {
    return src([
      './src/patterns/{global,layout,components}/**/*{.png,.jpg,.svg}'
    ])
      .pipe(
        new Transform({
          objectMode: true,
          transform(file, encoding, callback) {
            if (file.isNull()) {
              callback(null, file);
              return;
            }
            if (file.isStream()) {
              callback(new Error(`Cannot optimize streamed image: ${file.path}`));
              return;
            }

            optimizeAsset(file)
              .then((contents) => {
                file.contents = contents;
                callback(null, file);
              })
              .catch(callback);
          }
        })
      )
      .pipe(
        rename(function(path) {
          path.dirname = '';
          return path;
        })
      )
      .pipe(dest('./dist/images'));
  }
};

import js from '@eslint/js';
import { defineConfig, globalIgnores } from 'eslint/config';
import globals from 'globals';

export default defineConfig([
    globalIgnores([
        'eslint.config.mjs',
        '.dev/ci/*.mjs',
        '.dev/architecture-handbook/**',
        '**/{.tmp,vendor,third-party,upstream,build,dist,generated,env-production*,env-test}/**',
    ]),
    js.configs.recommended,
    {
        languageOptions: { globals: globals.browser },
        rules: {
            eqeqeq: 'error',
            'no-var': 'error',
            'prefer-const': 'error',
            'no-eval': 'error',
            'no-implied-eval': 'error',
            'no-global-assign': 'error',
        },
    },
    {
        files: ['**/*.js'],
        languageOptions: {
            sourceType: 'script',
            // Only for classic scripts loaded after native jQuery in the Console or Portal.
            globals: { $: 'readonly', jQuery: 'readonly' },
        },
    },
]);

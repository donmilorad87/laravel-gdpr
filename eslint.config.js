import js from '@eslint/js';
import globals from 'globals';

// Blazing Sun family standard (reference: Medical's eslint.config.js). Browser code: vanilla ES modules the host
// bundles with Vite; resources/js/tests and this config run on Node.
export default [
    { ignores: ['node_modules/', 'vendor/'] },
    js.configs.recommended,
    {
        files: ['resources/js/**/*.js'],
        languageOptions: { ecmaVersion: 'latest', sourceType: 'module', globals: { ...globals.browser } },
        rules: { eqeqeq: 'error', 'prefer-const': 'error', 'no-var': 'error' },
    },
    {
        files: ['resources/js/tests/**', '*.config.js'],
        languageOptions: { sourceType: 'module', globals: { ...globals.node } },
    },
];

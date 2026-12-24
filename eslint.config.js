import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';
import globals from 'globals';

export default [
    { files: ['resources/js/**/*.{js,vue}'] },
    { ignores: ['public/**', 'vendor/**', 'storage/**'] },
    js.configs.recommended,
    ...vue.configs['flat/recommended'],
    prettier,
    {
        languageOptions: {
            // route() comes from Ziggy and is set in app.js.
            globals: { ...globals.browser, route: 'readonly' },
        },
        rules: {
            'no-unused-vars': ['error', { ignoreRestSiblings: true }],
            // Pages are named by their folder: leads/Index.vue.
            'vue/multi-word-component-names': 'off',
            // The server names the props of a page, in snake_case, and always sends them.
            'vue/prop-name-casing': 'off',
            'vue/require-default-prop': 'off',
            // The itinerary editor and the paper in it write in one shared object.
            'vue/no-mutating-props': ['error', { shallowOnly: true }],
        },
    },
];

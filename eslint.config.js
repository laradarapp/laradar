import vue from 'eslint-plugin-vue';
import globals from 'globals';

// Catches defects, not cosmetics. Stylistic rules stay off.
export default [
    ...vue.configs['flat/essential'],
    {
        files: ['**/*.{js,vue}'],
        languageOptions: {
            globals: globals.browser,
        },
        rules: {
            eqeqeq: 'error',
            'no-const-assign': 'error',
            'no-debugger': 'error',
            'no-dupe-keys': 'error',
            'no-empty': 'error',
            'no-undef': 'error',
            'no-unreachable': 'error',
            'no-unused-vars': 'error',
            // Pages are named after their action, such as Environments/Index.
            'vue/multi-word-component-names': 'off',
            'vue/block-order': ['error', { order: ['script', 'template'] }],
        },
    },
];

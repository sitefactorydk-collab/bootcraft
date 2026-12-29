import tseslint from 'typescript-eslint';

export default tseslint.config(
    { ignores: ['dist/', 'vendor/', 'joomla/component/'] },
    ...tseslint.configs.strict,
    ...tseslint.configs.stylistic,
    { rules: { '@typescript-eslint/no-empty-function': 'off' } },
);

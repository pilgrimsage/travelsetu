import { reactive } from 'vue';

/** One shared "are you sure" box, drawn by the layout. */
export const question = reactive({ open: false, title: '', text: '', action: 'Yes', danger: false, resolve: null });

export function ask(title, { text = '', action = 'Yes', danger = false } = {}) {
    return new Promise((resolve) => Object.assign(question, { open: true, title, text, action, danger, resolve }));
}

export function answer(value) {
    question.open = false;
    question.resolve?.(value);
}

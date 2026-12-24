<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import Stars from '@/components/ui/Stars.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps({
    token: { type: String, required: true },
    trip: { type: Object, default: null },
    name: { type: String, default: '' },
    sent: { type: Object, default: null },
    share: { type: Object, default: null },
});

const words = ['', 'Bad', 'Not good', 'Okay', 'Good', 'Loved it'];
const form = useForm({ rating: 0, body: '', would_recommend: null });
const over = ref(0);
const shown = computed(() => over.value || form.rating);
const send = () => form.post(route('public.review.store', props.token), { preserveScroll: 'errors' });
const invite = computed(() =>
    props.share?.friend
        ? `https://wa.me/?text=${encodeURIComponent(`I travelled with them and can recommend them. Tell them where you want to go: ${props.share.friend}`)}`
        : null,
);
</script>

<template>
    <PublicLayout width="480px">
        <section v-if="sent" class="card text-center sm:!p-8">
            <Stars :value="sent.rating" :size="28" />
            <h1 class="title mt-3">Thank you{{ name ? `, ${name}` : '' }}</h1>
            <p class="mt-2 text-ink2">
                {{
                    sent.rating >= 4
                        ? 'It makes us happy that you had a good trip.'
                        : 'We are sorry it was not perfect. A person reads this today and writes back to you.'
                }}
            </p>
            <template v-if="share">
                <div v-if="share.public" class="panel mt-6">
                    <p>
                        {{
                            sent.rating >= 4
                                ? 'Could you say the same in public? It takes one more minute and helps us a lot.'
                                : 'You can also tell other travellers in public.'
                        }}
                    </p>
                    <a
                        :href="share.public"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-lg mt-3 w-full"
                        :class="sent.rating >= 4 ? 'btn-cta' : 'btn-ghost'"
                        ><Icon name="star" :size="18" />Write a public review</a
                    >
                </div>
                <div v-if="share.friend" class="panel mt-3">
                    <p>
                        Is a friend planning a trip? Send them your own link.{{
                            share.gift ? ` When they book, you both get ${share.gift}.` : ''
                        }}
                    </p>
                    <div class="mt-3 flex gap-2">
                        <a :href="invite" target="_blank" rel="noopener" class="btn btn-soft flex-1"
                            ><Icon name="brand-whatsapp" :size="17" />Send on WhatsApp</a
                        ><CopyButton :text="share.friend" label="Copy link" class="btn btn-ghost" />
                    </div>
                </div>
            </template>
        </section>

        <form v-else class="card sm:!p-8" @submit.prevent="send">
            <div class="text-center">
                <h1 class="title">Hi{{ name ? ` ${name}` : '' }}, how was your trip?</h1>
                <p v-if="trip" class="mt-1.5 text-ink3">{{ trip.title }}</p>
            </div>
            <fieldset class="mt-6 text-center">
                <legend class="sr-only">Your rating</legend>
                <div class="inline-flex" @mouseleave="over = 0">
                    <label
                        v-for="n in 5"
                        :key="n"
                        class="cursor-pointer rounded-xl p-1.5 has-focus-visible:outline-2 has-focus-visible:outline-g500"
                        @mouseenter="over = n"
                    >
                        <input
                            v-model.number="form.rating"
                            type="radio"
                            name="rating"
                            :value="n"
                            class="sr-only"
                            :aria-label="`${n} of 5, ${words[n]}`"
                        />
                        <svg
                            width="42"
                            height="42"
                            viewBox="0 0 24 24"
                            :fill="n <= shown ? '#eda100' : 'var(--line)'"
                            class="transition-colors"
                            aria-hidden="true"
                        >
                            <path d="M12 2.6l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.5l-5.9 3.1 1.2-6.5L2.5 9.5l6.6-.9z" />
                        </svg>
                    </label>
                </div>
                <p class="h-6 font-medium text-ink2" aria-live="polite">{{ words[shown] }}</p>
                <p v-if="form.errors.rating" class="error" role="alert">{{ form.errors.rating }}</p>
            </fieldset>
            <fieldset class="mt-5 text-center">
                <legend class="mb-2 w-full font-medium">Would you travel with us again or tell a friend?</legend>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="[value, label, icon] in [
                            [true, 'Yes', 'thumb-up'],
                            [false, 'Not really', 'x'],
                        ]"
                        :key="label"
                        type="button"
                        class="btn btn-lg"
                        :class="form.would_recommend === value ? 'btn-solid' : 'btn-ghost'"
                        :aria-pressed="form.would_recommend === value"
                        @click="form.would_recommend = value"
                    >
                        <Icon :name="icon" :size="18" />{{ label }}
                    </button>
                </div>
                <p v-if="form.errors.would_recommend" class="error" role="alert">{{ form.errors.would_recommend }}</p>
            </fieldset>
            <Field
                v-slot="{ id }"
                :label="shown && shown <= 3 ? 'What should we do better?' : 'What did you like most?'"
                optional
                class="mt-5"
                :error="form.errors.body"
            >
                <textarea :id="id" v-model="form.body" class="input" rows="4" maxlength="2000" />
            </Field>
            <button type="submit" class="btn btn-cta btn-lg mt-5 w-full" :disabled="form.processing">
                {{ form.processing ? 'Sending…' : 'Send' }}
            </button>
        </form>
    </PublicLayout>
</template>

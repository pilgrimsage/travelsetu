<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/ui/Field.vue';

defineProps({ email: { type: String, required: true } });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const change = () =>
    password.put(route('user-password.update'), {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onSuccess: () => ((saved.value = true), password.reset()),
        onError: () => password.reset('password', 'password_confirmation'),
    });
const saved = ref(false);
</script>

<template>
    <form class="card" @submit.prevent="change">
        <h2 class="h3">Password</h2>
        <p class="sub mt-0.5">Changing it signs you out on your other devices.</p>
        <div class="mt-4 flex flex-col gap-4">
            <input type="text" :value="email" autocomplete="username" class="hidden" readonly />
            <Field v-slot="{ id }" label="Current password" :error="password.errors.current_password"
                ><input :id="id" v-model="password.current_password" type="password" class="input" autocomplete="current-password"
            /></Field>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="New password" :error="password.errors.password"
                    ><input
                        :id="id"
                        v-model="password.password"
                        type="password"
                        class="input"
                        autocomplete="new-password"
                        @input="saved = false" /></Field
                ><Field v-slot="{ id }" label="The same again"
                    ><input :id="id" v-model="password.password_confirmation" type="password" class="input" autocomplete="new-password"
                /></Field>
            </div>
        </div>
        <div class="mt-4 flex items-center gap-3">
            <button class="btn btn-solid btn-sm" :disabled="password.processing || !password.password">Change password</button
            ><span v-if="saved" class="badge tone-green" role="status"><Icon name="check" :size="13" />Changed</span>
        </div>
    </form>
</template>

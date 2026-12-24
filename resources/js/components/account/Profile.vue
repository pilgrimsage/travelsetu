<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PasswordForm from '@/components/account/PasswordForm.vue';
import TwoFactor from '@/components/account/TwoFactor.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';
import { plural } from '@/lib/format';
import { useUnsaved } from '@/lib/unsaved';

const props = defineProps({ desk: { type: Object, required: true } });
const me = computed(() => props.desk.user);
const fields = () => ({
    name: me.value.name,
    email: me.value.email,
    phone: me.value.phone ?? '',
    language: me.value.language ?? '',
    speciality: me.value.speciality ?? '',
    current_password: '',
});
const form = useForm(fields());
const save = () => form.patch(route('account.profile'), { preserveScroll: true, onSuccess: () => (form.defaults(fields()), form.reset()) });
useUnsaved(() => form.isDirty && !form.processing);

const picture = (photo) =>
    router.post(route('account.photo'), { photo }, { preserveScroll: true, preserveState: true, forceFormData: true });
const noPicture = () => router.delete(route('account.photo.destroy'), { preserveScroll: true, preserveState: true });

const leaving = ref(false);
const leave = useForm({ password: '' });
const signOut = () =>
    leave.delete(route('account.sessions.destroy'), { preserveScroll: true, onSuccess: () => ((leaving.value = false), leave.reset()) });
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <form class="card" @submit.prevent="save">
            <h2 class="h3">Your details</h2>
            <p class="sub mt-0.5">How your team and your travellers see you.</p>
            <div class="mt-4 flex items-center gap-4 border-b border-line pb-5">
                <Avatar :name="me.name" :photo="me.photo" :size="68" />
                <div class="min-w-0">
                    <p class="text-[13px] font-semibold">Profile photo</p>
                    <p class="hint">JPG, PNG or WebP, up to 4 MB</p>
                    <div class="mt-2 flex gap-2">
                        <FileButton accept="image/jpeg,image/png,image/webp" :max-mb="4" class="btn btn-ghost btn-sm" @pick="picture"
                            ><Icon name="upload" :size="15" />{{ me.photo ? 'Replace' : 'Upload' }}</FileButton
                        ><button v-if="me.photo" type="button" class="btn btn-plain btn-sm" @click="noPicture">Remove</button>
                    </div>
                </div>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Name" :error="form.errors.name"
                    ><input :id="id" v-model="form.name" class="input" maxlength="120" autocomplete="name"
                /></Field>
                <Field v-slot="{ id }" label="Role" hint="Only the owner can change roles."
                    ><input :id="id" :value="me.role" class="input" disabled
                /></Field>
                <Field v-slot="{ id }" label="Email" :error="form.errors.email"
                    ><input :id="id" v-model="form.email" type="email" class="input" maxlength="255" autocomplete="email"
                /></Field>
                <Field v-slot="{ id }" label="Phone" :error="form.errors.phone" optional
                    ><input :id="id" v-model="form.phone" type="tel" class="input" maxlength="30" placeholder="+91" autocomplete="tel"
                /></Field>
                <Field
                    v-if="form.email.trim().toLowerCase() !== me.email"
                    v-slot="{ id }"
                    class="sm:col-span-2"
                    label="Your current password"
                    :error="form.errors.current_password"
                    hint="We ask because this email is how you sign in. You get a link to confirm the new one."
                    ><input :id="id" v-model="form.current_password" type="password" class="input" autocomplete="current-password"
                /></Field>
                <Field v-slot="{ id }" label="Language" optional :error="form.errors.language"
                    ><input :id="id" v-model="form.language" class="input" list="languages" maxlength="40" /><datalist id="languages">
                        <option
                            v-for="name in [
                                'English',
                                'Hindi',
                                'Bengali',
                                'Gujarati',
                                'Kannada',
                                'Malayalam',
                                'Marathi',
                                'Nepali',
                                'Punjabi',
                                'Tamil',
                                'Telugu',
                            ]"
                            :key="name"
                            :value="name"
                        /></datalist
                ></Field>
                <Field v-slot="{ id }" label="You know best" optional :error="form.errors.speciality"
                    ><input :id="id" v-model="form.speciality" class="input" maxlength="160" placeholder="Bhutan, honeymoons"
                /></Field>
            </div>
            <div class="mt-5 flex items-center gap-2 border-t border-line pt-4">
                <button class="btn btn-solid btn-sm" :disabled="!form.isDirty || form.processing">Save</button
                ><button v-if="form.isDirty" type="button" class="btn btn-ghost btn-sm" @click="(form.reset(), form.clearErrors())">
                    Undo
                </button>
            </div>
        </form>

        <div class="flex flex-col gap-3">
            <PasswordForm :email="me.email" />
            <TwoFactor :state="desk.two_factor" />
            <section class="card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="h3">Where you are signed in</h2>
                    <p class="sub mt-0.5">
                        {{ desk.other_devices ? `Here and on ${plural(desk.other_devices, 'other device')}.` : 'Only on this device.' }}
                    </p>
                </div>
                <button v-if="desk.other_devices" type="button" class="btn btn-ghost btn-sm" @click="leaving = true">
                    Sign out elsewhere
                </button>
            </section>
        </div>
    </div>

    <Modal v-model:open="leaving" title="Sign out everywhere else?" sub="This device stays signed in." width="430px">
        <form id="leave-form" @submit.prevent="signOut">
            <Field v-slot="{ id }" label="Your password" :error="leave.errors.password"
                ><input :id="id" v-model="leave.password" type="password" class="input" autocomplete="current-password"
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="leaving = false">Cancel</button
            ><button form="leave-form" class="btn btn-solid" :disabled="leave.processing || !leave.password">
                Sign out elsewhere
            </button></template
        >
    </Modal>
</template>

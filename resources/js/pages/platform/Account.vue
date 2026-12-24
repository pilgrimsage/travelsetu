<script setup>
import { Head } from '@inertiajs/vue3';
import PasswordForm from '@/components/account/PasswordForm.vue';
import TwoFactor from '@/components/account/TwoFactor.vue';
import PageHead from '@/components/ui/PageHead.vue';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
defineProps({ me: { type: Object, required: true } });
</script>

<template>
    <Head title="Account" />
    <PageHead title="Your account" :sub="`${me.name}, ${me.email}`" />
    <div class="grid max-w-[900px] items-start gap-3 lg:grid-cols-2">
        <PasswordForm :email="me.email" /><TwoFactor :state="me.two_factor" />
    </div>
</template>

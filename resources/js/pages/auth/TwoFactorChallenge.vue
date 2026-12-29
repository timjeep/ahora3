<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';

const showRecoveryInput = ref(false);
const code = ref('');

const pageTitle = wTrans('auth.two_factor_title');
const codeDescription = wTrans('auth.two_factor_description');
const recoveryTitle = wTrans('auth.recovery_code_title');
const recoveryDescription = wTrans('auth.recovery_code_description');
const continueLabel = wTrans('auth.continue');
const orYouCan = wTrans('auth.or_you_can');
const useAuthenticationCode = wTrans('auth.login_using_authentication_code');
const useRecoveryCode = wTrans('auth.login_using_recovery_code');
const recoveryPlaceholder = wTrans('auth.enter_recovery_code');

const title = computed(() => (showRecoveryInput.value ? recoveryTitle.value : pageTitle.value));
const description = computed(() => (showRecoveryInput.value ? recoveryDescription.value : codeDescription.value));
const toggleLabel = computed(() => (showRecoveryInput.value ? useAuthenticationCode.value : useRecoveryCode.value));

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <AuthCardLayout :title="title" :description="description">
    <Head :title="pageTitle" />

    <div class="space-y-6">
        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError :message="errors.code" />
                </div>
                <Button type="submit" class="w-full" :disabled="processing">{{ continueLabel }}</Button>
                <div class="text-center text-sm text-muted-foreground">
                    <span>{{ orYouCan }} </span>
                    <button
                        type="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ toggleLabel }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <Input
                    name="recovery_code"
                    type="text"
                    :placeholder="recoveryPlaceholder"
                    :autofocus="showRecoveryInput"
                    required
                />
                <InputError :message="errors.recovery_code" />
                <Button type="submit" class="w-full" :disabled="processing">{{ continueLabel }}</Button>

                <div class="text-center text-sm text-muted-foreground">
                    <span>{{ orYouCan }} </span>
                    <button
                        type="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ toggleLabel }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
    </AuthCardLayout>
</template>

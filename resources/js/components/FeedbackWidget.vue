<script setup lang="ts">
import { usePage, router } from '@inertiajs/vue3';
import axios from 'axios';
import html2canvas from 'html2canvas';
import { trans } from 'laravel-vue-i18n';
import { Bug, Camera, X, Loader2, CheckCircle2, AlertCircle } from 'lucide-vue-next';
import { ref, computed, onMounted } from 'vue';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import feedbackStore from '@/routes/feedback';


const page = usePage();
const isOpen = ref(false);
const isSubmitting = ref(false);
const submitStatus = ref<'idle' | 'submitting' | 'success' | 'error'>('idle');
const errorMessage = ref('');
const pageUrl = ref('');
const description = ref('');
const additionalDetails = ref('');
const screenshot = ref<File | null>(null);
const uploadedImage = ref<File | null>(null);
const screenshotPreview = ref<string | null>(null);
const imagePreview = ref<string | null>(null);
const widgetContainer = ref<HTMLElement | null>(null);

const isAuthenticated = computed(() => !!page.props.auth);

const descriptionPlaceholder = computed(() => trans('common.feedback_description_placeholder'));
const additionalDetailsPlaceholder = computed(() => trans('common.feedback_additional_placeholder'));

onMounted(() => {
    pageUrl.value = window.location.href;
});

const captureScreenshot = async () => {
    try {
        isSubmitting.value = true;
        
        // Temporarily close the dialog and hide the widget to avoid capturing them in the screenshot
        const wasOpen = isOpen.value;
        isOpen.value = false;
        
        // Hide the widget container (floating button)
        if (widgetContainer.value) {
            widgetContainer.value.style.visibility = 'hidden';
        }
        
        // Wait for dialog to fully close (animation duration + small buffer)
        await new Promise(resolve => setTimeout(resolve, 300));
        
        // Capture the screenshot
        const canvas = await html2canvas(document.body, {
            useCORS: true,
            logging: false,
            windowWidth: window.innerWidth,
            windowHeight: window.innerHeight,
        });
        
        // Restore widget visibility
        if (widgetContainer.value) {
            widgetContainer.value.style.visibility = 'visible';
        }
        
        // Reopen the dialog if it was open before
        if (wasOpen) {
            isOpen.value = true;
        }
        
        canvas.toBlob((blob) => {
            if (blob) {
                const file = new File([blob], 'screenshot.png', { type: 'image/png' });
                screenshot.value = file;
                screenshotPreview.value = URL.createObjectURL(blob);
            }
            isSubmitting.value = false;
        }, 'image/png');
    } catch (error) {
        console.error('Error capturing screenshot:', error);
        isSubmitting.value = false;
        // Make sure widget is visible and dialog is reopened if there was an error
        if (widgetContainer.value) {
            widgetContainer.value.style.visibility = 'visible';
        }
        isOpen.value = true;
    }
};

const handleImageUpload = (event: Event) => {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    if (file && file.type.startsWith('image/')) {
        uploadedImage.value = file;
        imagePreview.value = URL.createObjectURL(file);
    }
};

const removeScreenshot = () => {
    if (screenshotPreview.value) {
        URL.revokeObjectURL(screenshotPreview.value);
    }
    screenshot.value = null;
    screenshotPreview.value = null;
};

const removeImage = () => {
    if (imagePreview.value) {
        URL.revokeObjectURL(imagePreview.value);
    }
    uploadedImage.value = null;
    imagePreview.value = null;
};

const resetForm = () => {
    description.value = '';
    additionalDetails.value = '';
    removeScreenshot();
    removeImage();
    pageUrl.value = window.location.href;
    submitStatus.value = 'idle';
    errorMessage.value = '';
};

const submitFeedback = async () => {
    if (!description.value.trim()) {
        return;
    }

    isSubmitting.value = true;
    submitStatus.value = 'submitting';
    errorMessage.value = '';

    try {
        const formData = new FormData();
        formData.append('description', description.value);
        formData.append('page_url', pageUrl.value);
        if (additionalDetails.value) {
            formData.append('additional_details', additionalDetails.value);
        }
        if (screenshot.value) {
            formData.append('screenshot', screenshot.value);
        }
        if (uploadedImage.value) {
            formData.append('image', uploadedImage.value);
        }

        await axios.post(feedbackStore.store.url(), formData, {
            headers: {
                'Content-Type': 'multipart/form-data',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        // Success - show success state (don't close modal yet)
        submitStatus.value = 'success';
    } catch (error: any) {
        console.error('Error submitting feedback:', error);
        submitStatus.value = 'error';
        errorMessage.value = error.response?.data?.message || trans('common.feedback_submit_error');
    } finally {
        isSubmitting.value = false;
    }
};

const handleClose = () => {
    isOpen.value = false;
    resetForm();
};

const handleCloseAfterSubmit = () => {
    isOpen.value = false;
    resetForm();
};
</script>

<template>
    <div v-if="isAuthenticated" ref="widgetContainer" class="fixed bottom-4 right-4 z-1000">
        <Dialog v-model:open="isOpen">
            <DialogTrigger as-child>
                <Button
                    class="h-10 w-10 rounded-full shadow-lg hover:shadow-xl transition-all"
                    variant="default"
                    size="icon"
                    :aria-label="$t('Report a problem')"
                >
                    <Bug class="h-10 w-10 text-red-700" />
                </Button>
            </DialogTrigger>
            <DialogContent class="max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{ $t('Report a Problem') }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('Help us improve by reporting any issues you encounter on this page.') }}
                    </DialogDescription>
                </DialogHeader>

                <!-- Success/Error Status Messages -->
                <div v-if="submitStatus === 'success'" class="mb-4 p-4 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-md">
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="h-5 w-5 text-green-600 dark:text-green-400" />
                        <p class="text-sm font-medium text-green-800 dark:text-green-200">
                            {{ $t('Feedback submitted successfully!') }}
                        </p>
                    </div>
                </div>

                <div v-if="submitStatus === 'error'" class="mb-4 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-md">
                    <div class="flex items-center gap-2">
                        <AlertCircle class="h-5 w-5 text-red-600 dark:text-red-400" />
                        <p class="text-sm font-medium text-red-800 dark:text-red-200">
                            {{ errorMessage }}
                        </p>
                    </div>
                </div>

                <!-- Loading State -->
                <div v-if="submitStatus === 'submitting'" class="mb-4 p-4 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-md">
                    <div class="flex items-center gap-2">
                        <Loader2 class="h-5 w-5 text-blue-600 dark:text-blue-400 animate-spin" />
                        <p class="text-sm font-medium text-blue-800 dark:text-blue-200">
                            {{ $t('Submitting feedback...') }}
                        </p>
                    </div>
                </div>

                <div v-if="submitStatus !== 'success' && submitStatus !== 'error'" class="space-y-4 py-4">
                    <!-- Page URL (read-only) -->
                    <div class="space-y-2">
                        <Label for="page_url">{{ $t('Current Page') }}</Label>
                        <input
                            id="page_url"
                            type="text"
                            :value="pageUrl"
                            readonly
                            class="flex h-10 w-full rounded-md border border-input bg-muted/50 px-3 py-2 text-base text-foreground ring-offset-background cursor-default md:text-sm"
                        />
                    </div>

                    <!-- Description (required) -->
                    <div class="space-y-2">
                        <Label for="description">
                            {{ $t('Description') }} <span class="text-destructive">*</span>
                        </Label>
                        <textarea
                            id="description"
                            v-model="description"
                            :disabled="isSubmitting"
                            class="flex min-h-[100px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            :placeholder="descriptionPlaceholder"
                            required
                        />
                    </div>

                    <!-- Additional Details (optional) -->
                    <div class="space-y-2">
                        <Label for="additional_details">{{ $t('Additional Details') }}</Label>
                        <textarea
                            id="additional_details"
                            v-model="additionalDetails"
                            :disabled="isSubmitting"
                            class="flex min-h-[80px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            :placeholder="additionalDetailsPlaceholder"
                        />
                    </div>

                    <!-- Screenshot Section -->
                    <div class="space-y-2">
                        <Label>{{ $t('Screenshot (widget will be hidden during the screenshot capture)') }}</Label>
                        <div class="flex gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="captureScreenshot"
                                :disabled="isSubmitting"
                            >
                                <Camera class="h-4 w-4 mr-2" />
                                {{ $t('Capture Screenshot') }}
                            </Button>
                            <div v-if="screenshotPreview" class="relative">
                                <img
                                    :src="screenshotPreview"
                                    :alt="$t('Screenshot preview')"
                                    class="h-20 w-auto rounded border"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="absolute -top-2 -right-2 h-6 w-6 rounded-full bg-destructive text-destructive-foreground hover:bg-destructive/90"
                                    @click="removeScreenshot"
                                    :disabled="isSubmitting"
                                >
                                    <X class="h-3 w-3" />
                                </Button>
                            </div>
                        </div>
                    </div>

                    <!-- Image Upload Section -->
                    <div class="space-y-2">
                        <Label>{{ $t('Upload Image') }}</Label>
                        <div class="flex gap-2">
                            <Input
                                type="file"
                                accept="image/*"
                                @change="handleImageUpload"
                                :disabled="isSubmitting"
                                class="cursor-pointer disabled:cursor-not-allowed"
                            />
                            <div v-if="imagePreview" class="relative">
                                <img
                                    :src="imagePreview"
                                    :alt="$t('Image preview')"
                                    class="h-20 w-auto rounded border"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="absolute -top-2 -right-2 h-6 w-6 rounded-full bg-destructive text-destructive-foreground hover:bg-destructive/90"
                                    @click="removeImage"
                                    :disabled="isSubmitting"
                                >
                                    <X class="h-3 w-3" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter>
                    <template v-if="submitStatus === 'success' || submitStatus === 'error'">
                        <Button
                            type="button"
                            @click="handleCloseAfterSubmit"
                        >
                            {{ $t('Close') }}
                        </Button>
                    </template>
                    <template v-else>
                        <Button
                            type="button"
                            variant="outline"
                            @click="handleClose"
                            :disabled="isSubmitting"
                        >
                            {{ $t('Cancel') }}
                        </Button>
                        <Button
                            type="button"
                            @click="submitFeedback"
                            :disabled="isSubmitting || !description.trim()"
                        >
                            <Loader2 v-if="isSubmitting" class="mr-2 h-4 w-4 animate-spin" />
                            {{ $t('Submit Feedback') }}
                        </Button>
                    </template>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
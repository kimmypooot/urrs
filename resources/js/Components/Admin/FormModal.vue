<script setup>
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';

/**
 * A window around one form: the fields go in the default slot, Save sits in the
 * footer and submits it. `id` ties the footer button to the form.
 */
defineProps({
    open: { type: Boolean, required: true },
    title: { type: String, required: true },
    id: { type: String, required: true },
    submitLabel: { type: String, default: 'Save' },
    processing: { type: Boolean, default: false },
    size: { type: String, default: 'md' },
    tone: { type: String, default: 'primary' },
    icon: { type: String, default: null },
});

defineEmits(['close', 'submit']);
</script>

<template>
    <Modal :open="open" :title="title" :size="size" :tone="tone" :icon="icon" @close="$emit('close')">
        <form :id="`${id}-form`" class="space-y-4" @submit.prevent="$emit('submit')">
            <slot />
        </form>
        <template #footer>
            <Button variant="outline" @click="$emit('close')">Cancel</Button>
            <Button type="submit" :form="`${id}-form`" :disabled="processing">{{ submitLabel }}</Button>
        </template>
    </Modal>
</template>

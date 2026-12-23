<script setup>
import { nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';

/**
 * Asks for the reason before a receipt is cancelled or deleted, with the
 * consequence stated first (default slot). `method` and `url` are the request
 * the confirm button sends with { reason }; the server decides and answers.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
    title: { type: String, required: true },
    tone: { type: String, default: 'danger' },
    icon: { type: String, default: 'exclamation' },
    method: { type: String, required: true },
    url: { type: String, required: true },
    confirm: { type: String, required: true },
    id: { type: String, required: true },
    label: { type: String, default: 'Reason' },
});

const emit = defineEmits(['close']);

const form = useForm({ reason: '' });
const field = ref(null);

watch(() => props.open, async (open) => {
    if (!open) return;
    form.reset();
    form.clearErrors();
    await nextTick();
});

const submit = () =>
    form.submit(props.method, props.url, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
</script>

<template>
    <Modal :open="open" :title="title" :tone="tone" :icon="icon" size="md" @close="emit('close')">
        <form :id="`${id}-form`" class="space-y-4" @submit.prevent="submit">
            <Alert :tone="tone === 'danger' ? 'danger' : 'warning'"><slot /></Alert>
            <FormGroup :id="`${id}-reason`" :label="label" :error="form.errors.reason" required>
                <Textarea :id="`${id}-reason`" ref="field" v-model="form.reason" :rows="3" :maxlength="255" :invalid="Boolean(form.errors.reason)" required :placeholder="`Enter ${label.toLowerCase()}…`" />
            </FormGroup>
        </form>
        <template #footer>
            <Button variant="outline" @click="emit('close')">Close</Button>
            <Button :variant="tone === 'danger' ? 'danger' : 'primary'" type="submit" :form="`${id}-form`" :disabled="form.processing || !form.reason.trim()">{{ confirm }}</Button>
        </template>
    </Modal>
</template>

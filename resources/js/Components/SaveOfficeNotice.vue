<script setup>
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import { useSaveOffice } from '@/Composables/useSaveOffice';

/** For people who see every office: which office this page saves for, or that one must be chosen first. */
const { mustChoose, officeName } = useSaveOffice();
</script>

<template>
    <Alert v-if="mustChoose" tone="warning" class="mb-4">All offices are shown. Choose one office at the top of the page before saving.</Alert>
    <Alert v-else-if="officeName" tone="info" class="mb-4">Anything you save here is saved for <strong>{{ officeName }}</strong>.</Alert>
</template>

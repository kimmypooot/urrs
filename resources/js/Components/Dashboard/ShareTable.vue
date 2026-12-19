<script setup>
/** How the period's collections divide: a row each, with its share and a bar against the largest. */
defineProps({
    heading: { type: String, required: true },
    rows: { type: Array, required: true },
});

const count = (n) => Number(n).toLocaleString('en-PH');
const peso = (n) => `₱${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
</script>

<template>
    <div class="overflow-x-auto">
        <table class="data-table" data-density="compact">
            <thead>
                <tr>
                    <th scope="col">{{ heading }}</th>
                    <th scope="col" class="text-right">Receipts</th>
                    <th scope="col" class="text-right">Collections</th>
                    <th scope="col" class="w-24 text-right">Share</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in rows" :key="r.key">
                    <td class="min-w-32">{{ r.name }}</td>
                    <td class="text-right tabular-nums">{{ count(r.receipts) }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums">{{ peso(r.amount) }}</td>
                    <td class="text-right tabular-nums">
                        {{ r.share.toFixed(1) }}%
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-muted" role="presentation"><div class="h-full rounded-full bg-csc-blue-light" :style="{ width: `${Math.max(2, r.bar)}%` }" /></div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup lang="ts">
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import MoneyInput from "@/components/MoneyInput.vue";
import { formatMoney } from "@/lib/masks";
import { computed, ref, useId } from "vue";
import type { ServiceOption, ServiceSelection } from "@/types";

/**
 * Seleção de serviços do catálogo com valor negociado opcional (vazio = preço de
 * tabela). O v-model é `[{ id, amount|null }]`, com valores em centavos.
 *
 * Serviço indisponível (inativo ou excluído) só chega na edição de um orçamento
 * que já o tinha: aparece enquanto estiver marcado, com o selo "inativo", e some
 * da lista ao ser desmarcado.
 */
const props = defineProps<{
    services: ServiceOption[];
    modelValue: ServiceSelection[];
}>();

const emit = defineEmits<{
    (e: "update:modelValue", value: ServiceSelection[]): void;
}>();

const uid = useId();
const search = ref("");
const editing = ref<number | null>(null);

const selected = (id: number) => props.modelValue.find((item) => item.id === id);

const available = computed(() => props.services.filter((service) => service.is_available));

const visible = computed(() => props.services.filter((service) => service.is_available || !!selected(service.id)));

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return term ? visible.value.filter((service) => service.name.toLowerCase().includes(term)) : visible.value;
});

const allSelected = computed(() => available.value.length > 0 && available.value.every((service) => !!selected(service.id)));

function toggle(id: number, checked: boolean) {
    if (!checked && editing.value === id) {
        editing.value = null;
    }

    emit("update:modelValue", checked ? [...props.modelValue, { id, amount: null }] : props.modelValue.filter((item) => item.id !== id));
}

/** Marcar todos mantém os indisponíveis já marcados; desmarcar todos limpa tudo. */
function toggleAll(checked: boolean) {
    if (!checked) {
        emit("update:modelValue", []);

        return;
    }

    const missing = available.value.filter((service) => !selected(service.id)).map((service) => ({ id: service.id, amount: null }));

    emit("update:modelValue", [...props.modelValue, ...missing]);
}

function setAmount(id: number, amount: number | null) {
    emit("update:modelValue", props.modelValue.map((item) => (item.id === id ? { ...item, amount } : item)));
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Input v-model="search" placeholder="Buscar serviço..." class="max-w-sm" />
            <div class="flex items-center gap-2">
                <Checkbox
                    :id="`${uid}-all`"
                    :model-value="allSelected"
                    :disabled="!available.length"
                    @update:model-value="toggleAll($event === true)"
                />
                <label :for="`${uid}-all`" class="cursor-pointer text-sm">Selecionar todos</label>
            </div>
        </div>

        <p v-if="!visible.length" class="text-sm text-muted-foreground">Nenhum serviço cadastrado.</p>

        <div v-for="service in filtered" :key="service.id" class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-3">
            <div class="flex items-center gap-2">
                <Checkbox
                    :id="`${uid}-${service.id}`"
                    :model-value="!!selected(service.id)"
                    @update:model-value="toggle(service.id, $event === true)"
                />
                <label :for="`${uid}-${service.id}`" class="cursor-pointer">
                    <span class="font-medium">{{ service.name }}</span>
                    <Badge v-if="!service.is_available" variant="secondary" class="ml-2">inativo</Badge>
                    <span class="ml-2 text-sm text-muted-foreground">tabela: {{ formatMoney(service.price) }}</span>
                </label>
            </div>
            <div v-if="selected(service.id)" class="flex items-center gap-2">
                <template v-if="editing === service.id">
                    <MoneyInput
                        :model-value="selected(service.id)?.amount ?? service.price"
                        class="w-36"
                        @update:model-value="setAmount(service.id, $event)"
                    />
                    <Button type="button" size="sm" variant="ghost" @click="editing = null">OK</Button>
                </template>
                <template v-else>
                    <span class="text-sm">{{ formatMoney(selected(service.id)?.amount ?? service.price) }}</span>
                    <Button type="button" size="sm" variant="outline" @click="editing = service.id">Editar valor</Button>
                </template>
            </div>
        </div>
    </div>
</template>

<template>
  <!-- Tombol tanda ragu-ragu pada soal aktif (PG & Esai) -->
  <button type="button" class="btn btn-sm border-0 shadow-sm" :disabled="saving"
    :class="ragu ? 'btn-warning text-gray-800' : 'btn-outline-warning'"
    @click.prevent="$emit('toggle')">
    <i class="me-1" :class="saving ? 'fas fa-spinner fa-spin' : (ragu ? 'fas fa-check-square' : 'far fa-square')"></i>
    Ragu-ragu
  </button>
</template>

<script>
export default {
  name: 'RaguToggle',
  props: {
    ragu:   { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
  },
  emits: ['toggle'],
}
</script>

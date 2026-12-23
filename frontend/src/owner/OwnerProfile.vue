<script setup>
import ProfilePanel from '../ProfilePanel.vue'

defineProps({ user: { type: Object, required: true } })
const emit = defineEmits(['update-user', 'notify'])

function handleNotice(message, isError = false) {
  emit('notify', message, isError)
}
</script>

<template>
  <ProfilePanel
    :user="user"
    @update-user="emit('update-user', $event)"
    @notify="handleNotice"
  />
</template>

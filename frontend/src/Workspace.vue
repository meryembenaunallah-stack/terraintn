<script setup>
import PlayerApp from './player/PlayerApp.vue'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
  clubs: { type: Array, default: () => [] },
})
const emit = defineEmits(['update-user', 'notify', 'logout'])
</script>

<template>
  <PlayerApp
    :user="user"
    :cities="cities"
    :sports="sports"
    :clubs="clubs"
    @update-user="emit('update-user', $event)"
    @notify="emit('notify', $event)"
    @logout="emit('logout')"
  />
</template>

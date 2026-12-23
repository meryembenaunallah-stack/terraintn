<script setup>
import { reactive, ref, watch } from 'vue'
import { updatePassword, updateProfile } from './api'

const props = defineProps({ user: { type: Object, required: true } })
const emit = defineEmits(['update-user', 'notify'])
const profileForm = reactive({ name: '', email: '', phone: '' })
const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' })
const errors = ref({})
const busy = ref(false)

watch(() => props.user, (user) => {
  Object.assign(profileForm, { name: user.name, email: user.email, phone: user.phone || '' })
}, { immediate: true })

async function submitProfile() {
  busy.value = true
  errors.value = {}
  try {
    const result = await updateProfile({ ...profileForm })
    emit('update-user', result.user)
    emit('notify', result.message || 'Profil mis à jour.')
  } catch (error) {
    errors.value = error.errors || {}
    emit('notify', error.message, true)
  } finally {
    busy.value = false
  }
}

async function submitPassword() {
  busy.value = true
  errors.value = {}
  try {
    const result = await updatePassword({ ...passwordForm })
    Object.assign(passwordForm, { current_password: '', password: '', password_confirmation: '' })
    emit('notify', result.message || 'Mot de passe mis à jour.')
  } catch (error) {
    errors.value = error.errors || {}
    emit('notify', error.message, true)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="workspace-section">
    <h3>Informations personnelles</h3>
    <form class="inline-form profile-form" @submit.prevent="submitProfile">
      <label>Nom complet<input v-model="profileForm.name" maxlength="100" required /><small>{{ errors.name?.[0] }}</small></label>
      <label>Email<input v-model="profileForm.email" type="email" maxlength="150" required /><small>{{ errors.email?.[0] }}</small></label>
      <label>Téléphone<input v-model="profileForm.phone" inputmode="numeric" maxlength="8" placeholder="8 chiffres (facultatif)" /><small>{{ errors.phone?.[0] }}</small></label>
      <label>Rôle<input :value="user.role === 'owner' ? 'Propriétaire' : 'Joueur'" disabled /></label>
      <button class="confirm-booking" :disabled="busy">Enregistrer le profil →</button>
    </form>
    <h3 class="password-heading">Changer de mot de passe</h3>
    <form class="inline-form profile-form" @submit.prevent="submitPassword">
      <label>Mot de passe actuel<input v-model="passwordForm.current_password" type="password" autocomplete="current-password" required /><small>{{ errors.current_password?.[0] }}</small></label>
      <label>Nouveau mot de passe<input v-model="passwordForm.password" type="password" minlength="8" autocomplete="new-password" required /><small>{{ errors.password?.[0] }}</small></label>
      <label>Confirmer le mot de passe<input v-model="passwordForm.password_confirmation" type="password" minlength="8" autocomplete="new-password" required /></label>
      <button class="confirm-booking" :disabled="busy">Mettre à jour le mot de passe →</button>
    </form>
  </section>
</template>

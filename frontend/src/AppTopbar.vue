<script setup>
import { navigateTopbarLink, topbarLinkHref } from './topbarNavigation'

const props = defineProps({
  links: { type: Array, default: () => [] },
  activeKey: { type: String, default: '' },
  brandLabel: { type: String, default: '' },
  brandHref: { type: String, default: '#' },
  brandKey: { type: String, default: '' },
  navLabel: { type: String, default: 'Navigation principale' },
  mobileNav: { type: String, default: 'row' },
})
const emit = defineEmits(['navigate'])

function navigateBrand(event) {
  if (props.brandHref.startsWith('#') || !props.brandKey) return
  event.preventDefault()
  emit('navigate', props.brandKey)
}
</script>

<template>
  <header
    class="app-topbar"
    :class="{
      'app-topbar--workspace': brandLabel,
      'app-topbar--bottom-nav': mobileNav === 'bottom',
    }"
  >
    <a
      class="app-topbar-brand"
      :href="brandHref"
      :aria-label="`Terrain TN, ${brandLabel || 'accueil'}`"
      @click="navigateBrand"
    >
      <img class="app-topbar-logo" src="/terrain-tn-logo.png" alt="" />
      <span class="app-topbar-brand-copy">
        <span class="app-topbar-brand-name">terrain<span class="app-topbar-brand-accent">tn</span></span>
        <small v-if="brandLabel" class="app-topbar-brand-label">{{ brandLabel }}</small>
      </span>
    </a>

    <nav
      class="app-topbar-nav"
      :aria-label="navLabel"
      :style="mobileNav === 'bottom' ? { gridTemplateColumns: `repeat(${links.length}, minmax(0, 1fr))` } : undefined"
    >
      <a
        v-for="link in links"
        :key="link.key"
        :href="topbarLinkHref(link)"
        :class="{ 'app-topbar-link-active': activeKey === link.key }"
        :aria-current="activeKey === link.key ? 'page' : undefined"
        :aria-label="link.badge ? `${link.label}, ${link.badge} en attente` : undefined"
        @click="navigateTopbarLink($event, link, (key) => emit('navigate', key))"
      >
        <span>{{ link.label }}</span>
        <span v-if="link.badge" class="app-topbar-badge" aria-hidden="true">{{ link.badge }}</span>
      </a>
    </nav>

    <div class="app-topbar-account">
      <slot name="account" />
    </div>
  </header>
</template>

export function topbarLinkHref(link) {
  return link.href || link.path || '#'
}

export function navigateTopbarLink(event, link, emit) {
  const href = topbarLinkHref(link)
  const hash = href.startsWith('#') ? href.slice(1) : ''
  const targetExists = hash && document.getElementById(decodeURIComponent(hash))
  if (!targetExists) event.preventDefault()
  emit(link.key)
}

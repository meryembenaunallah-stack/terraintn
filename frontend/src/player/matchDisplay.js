export function getMatchDisplay(match) {
  const playersPresent = Math.max(1, Number(match.players_present) || 1)
  const playersNeeded = Math.max(0, Number(match.players_needed) || 0)
  const playersJoined = Math.max(0, Number(match.players_count) || 0)
  const totalPlayers = Number(match.total_players) || playersPresent + playersNeeded
  const filledPlayers = Number(match.filled_players) || playersPresent + playersJoined

  return {
    remainingPlayers: Math.max(0, Number(match.remaining_players) || playersNeeded - playersJoined),
    filledPlayers,
    totalPlayers,
    fillPercentage: totalPlayers ? Math.min(100, Math.round((filledPlayers / totalPlayers) * 100)) : 0,
  }
}

export function fillLabel(match) {
  const { filledPlayers, totalPlayers } = getMatchDisplay(match)
  return `${filledPlayers}/${totalPlayers} joueurs`
}

export function formatMatchPrice(price) {
  return `${Number(price || 0).toFixed(3)} TND`
}

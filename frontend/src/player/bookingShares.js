export function calculateMatchShares(price, playersPresent, playersNeeded) {
  const totalPlayers = Number(playersPresent) + Number(playersNeeded)
  if (!Number.isFinite(Number(price)) || totalPlayers <= 0 || Number(playersNeeded) <= 0) {
    return { playerShare: 0, organizerShare: 0 }
  }

  const priceValue = Number(price)
  const playerShare = Number((Math.ceil((priceValue / totalPlayers) / 0.1) * 0.1).toFixed(3))
  const organizerShare = Number((priceValue - playerShare * Number(playersNeeded)).toFixed(3))

  return { playerShare, organizerShare }
}

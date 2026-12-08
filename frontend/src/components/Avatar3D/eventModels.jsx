import { useRef } from "react"
import { useFrame } from "@react-three/fiber"
import { Sparkles } from "@react-three/drei"
import { Ball, Box, Cyl, Ring, Star } from "./parts"
import { Mantello } from "./itemModels"

/*
 * Oggetti esclusivi degli eventi del negozio (Settimana dei supereroi,
 * Settimana dei maghi). Stesse coordinate di itemModels.jsx:
 *   head/face   -> centro della testa (raggio 0.3, il viso guarda +z)
 *   handR/handL -> centro della mano
 *   tutto il resto -> corpo, piedi a y = 0
 * Solo archetipi con design nostro: niente loghi, costumi o oggetti di film.
 */

const PI = Math.PI

// ================================================================ Supereroi (evento)

// Emblema a stella sul petto della "Tuta del guardiano cosmico".
export function EmblemaCosmico() {
  return (
    <group position={[0, 0.8, 0.134]}>
      <Cyl rt={0.085} h={0.012} rotation={[PI / 2, 0, 0]} color="#1d1b2e" />
      <Ring r={0.085} tube={0.01} color="#49d6ff" glow="#49d6ff" glowIntensity={0.6} />
      <Star outer={0.06} inner={0.026} position={[0, 0, 0.012]} color="#ffd54a" glow="#ffd54a" glowIntensity={0.5} />
    </group>
  )
}

// Visore a fascia luminosa sugli occhi.
export function VisoreTattico() {
  return (
    <group position={[0, 0.035, 0]}>
      <Cyl rt={0.305} h={0.07} open start={PI * 0.25} length={PI * 1.5} seg={28} color="#2a2f45" />
      <Box args={[0.28, 0.05, 0.03]} radius={0.02} position={[0, 0, 0.29]} color="#49d6ff" glow="#49d6ff" glowIntensity={0.9} opacity={0.85} />
      {[-1, 1].map((s) => (
        <Ball key={s} r={0.022} position={[s * 0.2, 0, 0.215]} color="#ffd54a" />
      ))}
    </group>
  )
}

// Mantello blu notte con scintille di stelle.
export function MantelloStellare() {
  return (
    <group>
      <Mantello color="#1b2a6b" inner="#5b2fc9" height={0.82} collar="#49d6ff" />
      <Sparkles count={18} scale={[0.6, 0.8, 0.2]} size={2.4} position={[0, 0.55, -0.22]} color="#ffe9a8" speed={0.4} />
    </group>
  )
}

// ================================================================ Maghi (evento)

// Mantello viola con stelline che scendono.
export function MantelloStelleCadenti() {
  return (
    <group>
      <Mantello color="#3a1f6b" inner="#1b2a6b" height={0.84} collar="#d9a520" />
      {[
        [-0.12, 0.7],
        [0.1, 0.55],
        [-0.05, 0.4],
        [0.14, 0.3],
      ].map(([x, y]) => (
        <Star key={`${x}${y}`} outer={0.03} inner={0.013} position={[x, y, -0.26]} rotation={[0, PI, 0]} color="#ffd54a" glow="#ffd54a" glowIntensity={0.6} />
      ))}
    </group>
  )
}

// Piccolo calderone tenuto in mano, con bolle e vapore verde.
export function Calderone() {
  const bubbles = useRef()
  useFrame(({ clock }) => {
    if (bubbles.current) bubbles.current.position.y = 0.11 + Math.abs(Math.sin(clock.elapsedTime * 3)) * 0.02
  })

  return (
    // Inclinato verso chi guarda, cosi' si vede la pozione verde.
    <group position={[0.02, -0.06, 0.06]} rotation={[0.45, 0, 0]}>
      <Ball r={0.11} scale={[1, 0.85, 1]} color="#2b2b38" />
      <Ring r={0.085} tube={0.018} rotation={[PI / 2, 0, 0]} position={[0, 0.075, 0]} color="#3a3a4a" />
      <Cyl rt={0.08} h={0.01} position={[0, 0.08, 0]} color="#5ef26a" glow="#5ef26a" glowIntensity={0.8} outline={false} />
      <group ref={bubbles}>
        {[
          [-0.03, 0, 0.01],
          [0.03, 0.03, -0.02],
          [0, 0.06, 0.02],
        ].map(([x, y, z]) => (
          <Ball key={`${x}${y}`} r={0.018} position={[x, y, z]} color="#9dff8a" glow="#5ef26a" glowIntensity={0.7} outline={false} />
        ))}
      </group>
      <Sparkles count={8} scale={0.2} size={2} position={[0, 0.2, 0]} color="#9dff8a" speed={0.6} />
    </group>
  )
}

// Gufo marrone con una lettera nel becco: vola accanto all'avatar.
export function GufoPostino() {
  const owl = useRef()
  const wings = useRef()
  useFrame(({ clock }) => {
    const t = clock.elapsedTime
    if (owl.current) owl.current.position.y = 1.25 + Math.sin(t * 1.8) * 0.04
    if (wings.current) wings.current.children.forEach((w, i) => (w.rotation.z = (i ? -1 : 1) * (0.3 + Math.sin(t * 8) * 0.35)))
  })

  return (
    <group ref={owl} position={[0.5, 1.25, 0.05]} rotation={[0, -0.4, 0]}>
      <Ball r={0.1} scale={[1, 1.15, 0.95]} color="#8a5a34" />
      <Ball r={0.07} scale={[1, 1.1, 0.5]} position={[0, -0.02, 0.05]} color="#e6c79a" outline={false} />
      {[-1, 1].map((s) => (
        <group key={s}>
          <Ball r={0.033} position={[s * 0.04, 0.05, 0.08]} color="#ffd54a" />
          <Ball r={0.017} position={[s * 0.04, 0.05, 0.105]} color="#1d1b2e" outline={false} />
        </group>
      ))}
      <group ref={wings}>
        {[-1, 1].map((s) => (
          <group key={s} position={[s * 0.09, 0, 0]}>
            <Ball r={0.07} scale={[0.35, 1, 0.8]} position={[s * 0.03, -0.01, 0]} color="#6e4426" />
          </group>
        ))}
      </group>
      {/* lettera con sigillo */}
      <group position={[0, -0.03, 0.12]} rotation={[0.2, 0, 0.15]}>
        <Box args={[0.11, 0.07, 0.01]} radius={0.005} color="#fff4dc" />
        <Ball r={0.014} position={[0, 0, 0.008]} color="#c42828" outline={false} />
      </group>
    </group>
  )
}

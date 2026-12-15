import { useRef } from "react"
import { useFrame } from "@react-three/fiber"
import { Sparkles } from "@react-three/drei"
import { Ball, Box, Cone, Cyl, Ring, Star } from "./parts"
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

// ================================================================ Calendari a premi

// Scopa di saggina impugnata a meta' manico, setole in alto.
export function ScopaBefana() {
  return (
    <group rotation={[0.25, 0, 0.12]}>
      <Cyl rt={0.016} h={0.95} position={[0, 0.05, 0]} color="#8a5a34" />
      <Cone r={0.11} h={0.26} seg={14} position={[0, 0.6, 0]} rotation={[PI, 0, 0]} color="#e6c26a" />
      {[0.5, 0.55].map((y) => (
        <Ring key={y} r={0.045} tube={0.01} rotation={[PI / 2, 0, 0]} position={[0, y, 0]} color="#c42828" outline={false} />
      ))}
    </group>
  )
}

// Cono di cartone a fasce, di traverso sulla testa, con pompon dorato.
export function CappellinoCapodanno() {
  return (
    <group position={[0.06, 0.3, 0.02]} rotation={[0, 0, -0.22]}>
      <Cone r={0.15} h={0.34} seg={24} position={[0, 0.12, 0]} color="#1b2a6b" />
      <Ring r={0.148} tube={0.018} rotation={[PI / 2, 0, 0]} position={[0, -0.045, 0]} color="#ffd54a" />
      <Ring r={0.095} tube={0.012} rotation={[PI / 2, 0, 0]} position={[0, 0.08, 0]} color="#49d6ff" outline={false} />
      <Star outer={0.045} inner={0.02} position={[0, 0.03, 0.12]} rotation={[-0.4, 0, 0]} color="#ffd54a" glow="#ffd54a" glowIntensity={0.5} />
      <Ball r={0.045} position={[0, 0.3, 0]} color="#ffd54a" glow="#ffd54a" glowIntensity={0.3} />
      <Sparkles count={10} scale={0.5} size={2.2} position={[0, 0.2, 0]} color="#ffe9a8" speed={0.5} />
    </group>
  )
}

// Scialle di lana annodato davanti, con pois e frange.
export function ScialleBefana() {
  return (
    <group>
      <Cyl rt={0.14} rb={0.25} h={0.13} seg={28} position={[0, 0.93, 0]} color="#7b3f8f" />
      <Ring r={0.245} tube={0.016} rotation={[PI / 2, 0, 0]} position={[0, 0.87, 0]} color="#e8a33a" />
      {Array.from({ length: 9 }, (_, i) => (
        <Ball key={i} r={0.016} position={[Math.sin((i / 9) * PI * 2) * 0.207, 0.925, Math.cos((i / 9) * PI * 2) * 0.207]} color="#ffd54a" outline={false} />
      ))}
      <Ball r={0.042} position={[0, 0.9, 0.23]} color="#5d2d6e" />
      {[-1, 1].map((s) => (
        <Box key={s} args={[0.05, 0.14, 0.02]} radius={0.01} position={[s * 0.035, 0.82, 0.24]} rotation={[0, 0, s * 0.25]} color="#7b3f8f" />
      ))}
    </group>
  )
}

// Calza della Befana tenuta per il bordo, con caramelle che spuntano e una toppa.
export function CalzaBefana() {
  return (
    <group position={[0.02, 0, 0.07]} rotation={[0.1, 0.5, 0]}>
      {/* gamba, tallone e piede */}
      <Cyl rt={0.075} rb={0.065} h={0.2} position={[0, -0.12, 0]} color="#c42828" />
      <Ball r={0.07} position={[0, -0.23, 0]} color="#2f8a4a" />
      <Ball r={0.062} scale={[1, 0.95, 1.75]} position={[0, -0.24, 0.08]} color="#c42828" />
      <Ball r={0.05} position={[0, -0.24, 0.16]} color="#2f8a4a" />
      {/* bordo di lana */}
      <Cyl rt={0.092} h={0.06} position={[0, 0, 0]} color="#f7f3ea" />
      {/* toppa a stella */}
      <Star outer={0.04} inner={0.018} position={[0, -0.11, 0.078]} color="#ffd54a" />
      {/* dolci: bastoncino, caramella, cioccolatino, carbone */}
      {[0, 1, 2, 3].map((i) => (
        <Cyl key={i} rt={0.013} h={0.035} position={[-0.035, 0.045 + i * 0.035, 0]} color={i % 2 ? "#d62828" : "#f4f4f6"} outline={false} />
      ))}
      <Ring r={0.026} tube={0.013} arc={PI} position={[-0.009, 0.165, 0]} color="#d62828" outline={false} />
      <Ball r={0.032} position={[0.04, 0.05, 0.025]} color="#ff8fc0" />
      <Box args={[0.05, 0.06, 0.035]} radius={0.008} position={[0.02, 0.055, -0.04]} rotation={[0, 0.3, 0.2]} color="#7a4a26" />
      <Ball r={0.026} position={[0, 0.045, 0.05]} color="#2b2b38" />
    </group>
  )
}

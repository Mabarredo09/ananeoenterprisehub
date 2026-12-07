---
name: framer-motion
description: >-
  Implementation of Disney's 12 Classic Principles of Animation using Framer Motion (and Motion v12) in React.
  Use this skill whenever designing or coding motion, animations, transitions, or micro-interactions
  with Framer Motion (<motion.div>, AnimatePresence, useSpring, variants).
  Translates Squash & Stretch, Anticipation, Staging, Follow Through, Easing, Arcs,
  and Secondary Action into production-ready declarative React code.
---

# Framer Motion: Disney's 12 Animation Principles in React

Created from the animation framework by Dylan Tarre (`dylantarre/animation-principles`), this skill equips coding assistants with mathematical and physical models that map Disney's 12 Principles of Animation directly into Framer Motion's declarative API.

---

## The 12 Principles Mapped to Code

### 1. Squash and Stretch (Volume Conservation & Weight)
Conveys mass, impact, and elasticity. When an element hits a surface, it expands horizontally while compressing vertically, preserving perceived volume.

```tsx
<motion.div
  animate={{
    scaleX: [1, 1.25, 0.9, 1],
    scaleY: [1, 0.75, 1.1, 1],
  }}
  transition={{
    duration: 0.4,
    times: [0, 0.4, 0.7, 1],
    ease: "easeInOut"
  }}
/>
```

---

### 2. Anticipation (The Wind-Up)
Prepares the user's eye for an upcoming action through a brief preparatory counter-movement (e.g., dipping down before leaping up).

```tsx
const buttonVariants = {
  idle: { y: 0, scale: 1 },
  hover: {
    y: [-2, 2, -10],
    scale: [1, 0.96, 1.05],
    transition: {
      duration: 0.35,
      times: [0, 0.3, 1],
      ease: [0.16, 1, 0.3, 1]
    }
  }
};
```

---

### 3. Staging (Directing Focus & Visual Gravity)
Isolates attention to the primary subject by muting, blurring, or scaling secondary background elements.

```tsx
{/* Background Layer: Dim and Blur */}
<motion.div
  animate={{ opacity: 0.4, filter: "blur(4px)" }}
  transition={{ duration: 0.3 }}
/>

{/* Focus Hero Card: Elevate and Scale */}
<motion.div
  animate={{ scale: 1.03, y: -4, zIndex: 50 }}
  transition={{ type: "spring", stiffness: 300, damping: 25 }}
/>
```

---

### 4. Straight Ahead vs. Pose to Pose
In UI code, **Pose to Pose** translates to defining clean key visual variants (`idle`, `active`, `expanded`, `dismissed`), letting the interpolation engine calculate the intermediate path smoothly.

```tsx
const cardVariants = {
  collapsed: { height: 64, opacity: 0.9 },
  expanded: { 
    height: "auto", 
    opacity: 1,
    transition: { type: "spring", stiffness: 400, damping: 30 }
  }
};
```

---

### 5. Follow Through and Overlapping Action (Staggering & Tails)
Independent parts of an element settle at different times. When a modal opens, its header arrives first, followed sequentially by its body content and action buttons.

```tsx
const containerVariants = {
  hidden: { opacity: 0 },
  visible: {
    opacity: 1,
    transition: {
      staggerChildren: 0.06, // Natural staggered wave
      delayChildren: 0.1
    }
  }
};

const itemVariants = {
  hidden: { opacity: 0, y: 15 },
  visible: { 
    opacity: 1, 
    y: 0,
    transition: { duration: 0.4, ease: [0.16, 1, 0.3, 1] }
  }
};
```

---

### 6. Slow In and Slow Out (Natural Easing Curves)
Physical objects accelerate smoothly and decelerate to a stop; they never move with robotic linear speed.

```tsx
{/* The Quintessential Deceleration Curve (Natural, Snappy, Polished) */}
<motion.div
  initial={{ opacity: 0, y: 20 }}
  animate={{ opacity: 1, y: 0 }}
  transition={{
    duration: 0.5,
    ease: [0.16, 1, 0.3, 1] // Custom cubic-bezier (Fast in, gentle settle)
  }}
/>
```

---

### 7. Arcs (Organic Trajectories)
Natural motion follows curved trajectories rather than straight mechanical diagonals. Combine physics springs across `x` and `y` axes with differing dampening:

```tsx
<motion.div
  animate={{ x: 120, y: 80 }}
  transition={{
    x: { type: "spring", stiffness: 300, damping: 20 },
    y: { type: "spring", stiffness: 180, damping: 15 } // Differing spring creates curved arc path
  }}
/>
```

---

### 8. Secondary Action (Supporting Responses)
A subtle supporting reaction that reinforces the main action. When a card lifts up, its shadow softens and expands outward; when a toggle switches, an icon inside wiggles slightly.

```tsx
<motion.div
  whileHover={{
    y: -4,
    boxShadow: "0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04)"
  }}
  transition={{ duration: 0.2, ease: "easeOut" }}
/>
```

---

### 9. Timing & Weight Presets
The speed of an interaction establishes its physical weight:

| Interaction Type | Duration | Transition Curve | Perception |
| :--- | :--- | :--- | :--- |
| **Micro-Interactions (Toggles, checkboxes)** | 100ms – 150ms | `easeOut` | Immediate, feather-light |
| **Hover & Active Press** | 150ms – 200ms | `easeOut` or light spring | Responsive, tactile |
| **Dropdowns & Popovers** | 200ms – 250ms | `[0.16, 1, 0.3, 1]` | Crisp, prompt |
| **Modals & Drawers** | 300ms – 400ms | `[0.16, 1, 0.3, 1]` | Substantial, structural |
| **Page / Layout Transitions** | 400ms – 600ms | `[0.25, 1, 0.5, 1]` | Cinematic, graceful |

---

### 10. Exaggeration (Personality with Restraint)
Subtly amplify an interaction past literal reality to inject character, without crossing into cartoonish distraction.

```tsx
<motion.button
  whileTap={{ scale: 0.94 }}
  whileHover={{ scale: 1.03 }}
  transition={{ type: "spring", stiffness: 450, damping: 17 }}
>
  Order System
</motion.button>
```

---

### 11. Solid Drawing (Perspective & 3D Volume)
Maintain 3D visual volume and spatial coherence using perspective and proper pivot origins.

```tsx
<motion.div
  style={{ perspective: 1000, transformOrigin: "top center" }}
  initial={{ rotateX: -20, opacity: 0 }}
  animate={{ rotateX: 0, opacity: 1 }}
  transition={{ duration: 0.45, ease: [0.16, 1, 0.3, 1] }}
/>
```

---

### 12. Appeal (Charm & Fluidity)
The holistic synthesis: 60+ FPS performance, zero layout shifts, smooth exit animations with `<AnimatePresence>`, and graceful layout morphing with `layoutId`:

```tsx
import { AnimatePresence, motion } from 'framer-motion';

<AnimatePresence mode="wait">
  {selectedTab === 'specs' ? (
    <motion.div
      key="specs"
      initial={{ opacity: 0, y: 10 }}
      animate={{ opacity: 1, y: 0 }}
      exit={{ opacity: 0, y: -10 }}
      transition={{ duration: 0.2 }}
    >
      Solar System Specifications
    </motion.div>
  ) : (
    <motion.div
      key="bom"
      initial={{ opacity: 0, y: 10 }}
      animate={{ opacity: 1, y: 0 }}
      exit={{ opacity: 0, y: -10 }}
      transition={{ duration: 0.2 }}
    >
      Bill of Materials
    </motion.div>
  )}
</AnimatePresence>
```


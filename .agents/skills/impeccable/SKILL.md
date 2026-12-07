---
name: impeccable
description: >-
  World-class design director and UI craftsmanship engine for AI coding assistants.
  Use this skill whenever the user asks to design, redesign, style, critique, audit, polish,
  or elevate frontend user interfaces (HTML, CSS, Tailwind, React, Vue, Blade, PHP).
  Prevents "AI slop" (overused Inter font, default purple gradients, generic nested cards).
  Enforces surface modes (Persuade, Operate, Read, Experience), design token discipline,
  color contrast, typographic scales, spatial rhythm, and responsive craftsmanship.
  Provides commands: /impeccable critique, /impeccable audit, /impeccable polish,
  /impeccable bolder, /impeccable quieter, /impeccable typeset.
---

# Impeccable: Frontend Design & Craftsmanship Engine

Created from the design framework by Paul Bakaus, **Impeccable** turns the AI coding assistant from a generic code producer into an exacting Design Director. It eliminates generic "AI slop" and enforces award-winning design standards across all frontend work.

---

## 1. The Anti-Slop Manifesto

AI assistants frequently generate formulaic, uninspired interfaces that feel mass-produced:
- ❌ **The "AI Slop" Trap:** Defaulting to Inter or Roboto, purple-to-blue linear gradients, arbitrarily nested rounded cards (`rounded-xl` inside `rounded-xl`), muddy box-shadows, and generic pastel pill badges.
- ✅ **The Impeccable Standard:** Every component must have an intentional point of view, crisp visual hierarchy, deliberate typography pairing, tactile micro-interactions, and flawless spatial rhythm.

---

## 2. The Four Surface Modes

Before writing a line of CSS or markup, identify the **Surface Mode** of the UI:

### Mode 1: Persuade (Landing Pages, Marketing, Pricing)
- **Goal:** Drive conversion, elicit emotion, inspire trust, make a memorable impression.
- **Rules:**
  - High visual energy and strong editorial typography contrast.
  - Dramatic scale changes: Pair oversized display headlines with tight, crisp body text.
  - Immersive imagery, dynamic lighting, and subtle ambient motion.
  - Clear visual gravity leading to one primary call-to-action (CTA).

### Mode 2: Operate (Dashboards, Admin Portals, Internal Tools, Data Tables)
- **Goal:** Maximum task efficiency, rapid scanning, low cognitive fatigue, high information density.
- **Rules:**
  - High-density layouts with compact, scan-friendly line heights.
  - Neutral, calm backdrops (slate, zinc, or warm gray) that let data take center stage.
  - Explicit component states: default, hover, focus-visible, active, disabled, loading, empty, error.
  - Right-aligned numeric data; monospaced fonts for IDs, hashes, timestamps, and currency amounts.
  - Pinned table headers, sticky action toolbars, and scrollable container limits (`max-h-[85vh]`).

### Mode 3: Read (Documentation, Knowledge Bases, Long-form Articles)
- **Goal:** Flawless legibility, zero distraction, comfortable reading posture.
- **Rules:**
  - Optimal reading measure: Line length constrained strictly to **60–75 characters** (`max-w-prose` or `max-w-2xl`).
  - Proportional line-height: `1.6` to `1.75` for body text.
  - High contrast ratio (WCAG AAA) on clean, non-glare backgrounds.
  - Subhead hierarchy that allows effortless skimming.

### Mode 4: Experience (Interactive Demos, Portfolios, Onboarding Flows)
- **Goal:** Sensory delight, tactile feedback, exploration, brand storytelling.
- **Rules:**
  - Fluid choreography and physics-based spring transitions.
  - Layered depth, interactive hover magnetic states, and scroll-linked reveals.

---

## 3. Core Design Laws

### A. Typography & Scale
- **Never use random font sizes.** Adhere to an explicit typographic scale:
  - Display: `3.5rem - 4.5rem` (`text-6xl` to `text-7xl`), tight leading (`leading-none`), letter-spacing `-0.03em`.
  - H1 / Section Title: `2rem - 2.5rem` (`text-3xl` to `text-4xl`), font-weight 800-900, tracking `-0.02em`.
  - H2 / Subhead: `1.25rem - 1.5rem` (`text-xl` to `text-2xl`), font-weight 700.
  - Body: `0.875rem - 1rem` (`text-sm` to `text-base`), leading `1.5 - 1.6`.
  - Caption / Metadata: `0.6875rem - 0.75rem` (`text-[11px]` to `text-xs`), uppercase with tracking `0.05em - 0.1em`.
- **Pairing Principle:** Pair a high-character headline typeface (bold grotesk, geometric sans, or editorial serif) with an ultra-clean, legible body font.

### B. Color & Spatial Lighting
- **Ditch muddy drop-shadows.** Use multi-layered ambient shadows:
  ```css
  /* Crisp, tactile elevation instead of blurred smudge */
  box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05), 0 4px 6px -1px rgba(0, 0, 0, 0.03);
  ```
- **Concentric Border Radii Rule:**
  When nesting rounded containers, the outer radius MUST be larger than the inner radius:
  $$\text{Radius}_{\text{inner}} = \text{Radius}_{\text{outer}} - \text{Padding}$$
  If outer has `rounded-3xl` (24px) and padding is `p-4` (16px), inner container should be `rounded-lg` (8px).

### C. Tactile Feedback & Micro-Interactions
- Every interactive element must provide feedback:
  - Active press feedback: `active:scale-[0.98]` or `active:translate-y-0.5`.
  - Focus indicators: `focus-visible:ring-2 focus-visible:ring-offset-2`.
  - Hover states: Smooth `transition-all duration-150 ease-out`.

---

## 4. Impeccable Sub-Commands

When invoked or directed, execute these structured design workflows:

### `/impeccable critique`
Perform a design-director review evaluating:
1. **First Impression & POV:** Does it look bespoke or generic?
2. **Visual Hierarchy:** Where does the eye go first, second, third?
3. **Typography & Spacing:** Are font sizes and padding harmonized?
4. **Cognitive Load:** Is information clearly chunked?
*Output:* Strengths, weaknesses, and a concrete prioritization list.

### `/impeccable audit`
A systematic technical UI compliance check scoring across:
- **Accessibility:** WCAG AA/AAA contrast, ARIA landmarks, keyboard focus, tap targets (≥ 44px).
- **Responsive Layout:** Mobile view (360px), tablet (768px), desktop (1280px+), handling of text overflow.
- **Viewport Bounds:** No clipped modals, overflow containers properly using `overflow-y-auto`.
*Output:* Categorized severity fixes from **P0 (Critical blocking)** to **P3 (Visual polish)**.

### `/impeccable polish`
Direct code refinement focusing on:
- Normalizing irregular margin/padding gaps onto a 4px/8px grid.
- Replacing harsh black text with softened dark neutrals (`text-slate-900` or `text-zinc-800`).
- Adding smooth custom scrollbars and hover/active states.
- Ensuring button labels are actionable verbs.

### `/impeccable bolder`
Amplify the design's point of view:
- Increase typographic contrast; bump display headers by 1–2 scale steps.
- Deepen accent saturation and introduce bold asymmetric layout blocks.
- Add dramatic framing, solid borders, or high-contrast dark accents.

### `/impeccable quieter`
Subdue visual noise:
- Soften strong borders to subtle dividers (`border-slate-100`).
- Replace saturated backgrounds with muted surface tints (`bg-slate-50/60`).
- Reduce decorative elements and increase breathing room.


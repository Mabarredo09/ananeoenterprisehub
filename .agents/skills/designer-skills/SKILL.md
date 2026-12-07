---
name: designer-skills
description: >-
  Comprehensive UI/UX design systems, visual hierarchy, and product design heuristics.
  Use this skill when designing complex web applications, multi-step workflows,
  data visualization, form architecture, design tokens, responsive breakpoints,
  navigation systems, and accessibility guidelines (WCAG 2.1 AA/AAA).
  Provides structured design rules for layout composition, color systems, micro-copy,
  and interaction ergonomics.
---

# Designer Skills: UI/UX & Design Systems Framework

A comprehensive, production-tested design skill pack capturing the principles of senior product designers, design systems architects, and interaction engineers.

---

## 1. Design Token Architecture & System Foundations

Every serious application requires systematic tokens rather than ad-hoc hex codes and pixel values.

### A. Spatial & Sizing Scale (8pt Grid)
Use an 8-point base grid for macro-layout and 4-point for micro-elements:
- `4px` (`gap-1`, `p-1`): Micro-spacing (icon to text, tight badges)
- `8px` (`gap-2`, `p-2`): Compact element spacing (input internal padding)
- `12px` (`gap-3`, `p-3`): Card sub-element spacing
- `16px` (`gap-4`, `p-4`): Standard component padding (cards, dropdowns)
- `24px` (`gap-6`, `p-6`): Section internal gutters, modal padding
- `32px` (`gap-8`, `p-8`): Major section spacing
- `48px - 64px`: Macro page vertical breathing room

### B. Semantic Color Architecture
Divide colors strictly into role-based semantic layers:
1. **Surfaces / Backgrounds:**
   - Canvas: Base background (`bg-[#f8fafc]` or `bg-slate-950`)
   - Surface Layer 1: Content cards, panels (`bg-white` or `bg-slate-900`)
   - Surface Layer 2: Recessed wells, inputs (`bg-slate-50` or `bg-slate-800/60`)
   - Surface Layer 3: Popovers, elevated modals (`shadow-2xl ring-1 ring-black/5`)
2. **Text & Content Hierarchy:**
   - Primary: High contrast headings (`text-slate-900` or `text-white`)
   - Secondary: Supporting copy, labels (`text-slate-600` or `text-slate-300`)
   - Tertiary / Muted: Timestamps, placeholder text (`text-slate-400`)
3. **Intent / Status Tokens:**
   - Success: Emerald / Green (completed, live, positive balance)
   - Danger / Error: Rose / Red (failed, deleted, critical alert)
   - Warning: Amber / Orange (pending, on hold, action required)
   - Info / Accent: Cyan / Blue / Violet (informational, selected, active focus)

---

## 2. Visual Hierarchy & Scanning Patterns

Human eye tracking follows predictable behavioral paths:
- **F-Pattern (Data & Dashboards):** Users scan the top bar horizontally, drop down, scan a shorter horizontal line, then scan the left column vertically. Keep critical filters, summaries, and actions along these primary axes.
- **Z-Pattern (Hero & Landing Folds):** Users sweep top-left (logo/title), top-right (action/nav), diagonal down-left (features), and settle bottom-right (primary conversion button).

### Rules for Clear Hierarchy:
1. **Single Focal Point:** Every viewport or modal should have exactly ONE element that commands attention first.
2. **Squint Test:** Squint at the screen. If 5 different buttons compete for attention with identical bright colors, downgrade 4 of them to secondary/ghost variants.
3. **Chunking Law (Miller's Law):** Never present more than 5–7 unrelated items together. Group related inputs into captioned fieldsets, tabs, or step cards.

---

## 3. Data Tables & High-Density UI Ergonomics

For complex enterprise portals and SaaS tools:
- **Column Alignment:**
  - Text & Names: Left-aligned
  - Numbers, Currency, Quantities: Right-aligned (allows visual comparison of decimal digits)
  - Status Badges, Dates, Actions: Centered or Right-aligned
- **Dense Display Tactics:**
  - Sticky Headers: Table `<thead class="sticky top-0 z-10 bg-slate-100">`
  - Horizontal Row Contrast: Use subtle row borders (`divide-y divide-slate-100`) rather than heavy gridlines.
  - Interactive Rows: Add subtle hover states (`hover:bg-slate-50/80 transition-colors`).
  - Empty States: Never leave a table blank. Show a clear illustration/icon, a human-readable title ("No projects match your filter"), and a reset or create button.

---

## 4. Form Architecture & Input Ergonomics

- **Vertical Stacking:** Prefer single-column forms over complex multi-column forms. Multi-column forms disrupt the natural downward eye path.
- **Top-Aligned Labels:** Always place labels above inputs, not inside as placeholders. Placeholders disappear upon typing and impair cognitive memory.
- **Explicit Required Fields:** Indicate required fields with a clear visual marker (`*` in red or `(required)`).
- **Proactive Validation:**
  - Validate on blur, not on keystroke (don't scream errors at the user while they are still typing).
  - Clear error states immediately when the issue is corrected.
- **Action Button Hierarchy:**
  - Primary Action (e.g. "Save Quotation"): High-contrast filled button on the right.
  - Secondary Action (e.g. "Cancel"): Bordered ghost or text button on the left.

---

## 5. Accessibility (a11y) & Usability Heuristics

1. **Touch & Tap Target Size:** Minimum `44x44px` (or `48x48px` on mobile) for all buttons, checkboxes, and links.
2. **Color Blindness Safety:** Never rely solely on color to convey state. Always pair color with an icon (✓, ✕, ⚠) or descriptive text label.
3. **Contrast Compliance:**
   - Normal text (< 18pt): Minimum **4.5:1** contrast ratio against its background.
   - Large text (≥ 18pt or 14pt bold): Minimum **3:1** contrast ratio.
   - UI borders / interactive controls: Minimum **3:1** against adjacent background.
4. **Keyboard Navigation:** Every interactive element must be reachable via `Tab` and show a distinct `focus-visible` outline.


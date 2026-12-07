---
name: gsap-framer-scroll-animation
description: >-
  Production-grade scroll animations, scroll effects, parallax, scroll-triggered reveals,
  pinned sections, horizontal scrolling, and scroll progress indicators across vanilla JS,
  React, and Next.js. Covers GSAP ScrollTrigger (pinning, scrubbing, timelines, ScrollSmoother,
  matchMedia) and Framer Motion / Motion v12 (useScroll, useTransform, useSpring, whileInView).
  Use whenever the user mentions "animate on scroll", "parallax", "sticky section",
  "pin section", "horizontal scroll", or Apple-style interactive storytelling.
---

# GSAP & Framer Motion Scroll Animation Engine

A comprehensive reference for building production-grade, 60+ FPS scroll-driven animations, parallax effects, pinned storytelling sections, and micro-interactions.

---

## 1. Decision Matrix: GSAP vs. Framer Motion

Choose the optimal library based on framework and interaction complexity:

| Criterion | GSAP (ScrollTrigger) | Framer Motion (Motion v12) |
| :--- | :--- | :--- |
| **Best Stack** | Vanilla JS, Multi-page apps, SSR, React, Next.js | React, Next.js (Client Components) |
| **Pinning / Sticky Scenes** | Exceptional (bulletproof pinning with exact pixel scrub) | Basic sticky CSS; complex pinning is harder |
| **Horizontal Scroll** | Native (`xPercent` multi-section scrub) | Possible via `useScroll` + `useTransform` |
| **Component Micro-interactions** | Requires manual DOM refs | Declarative, intuitive React props |
| **Exit / Enter Layout Shifts** | Complex FLIP plugin | Native `<AnimatePresence>` & `layoutId` |
| **Bundle Size** | Lightweight core (~25kB) | Included with Motion package |

---

## 2. GSAP ScrollTrigger Architecture & Best Practices

### A. Core Setup & Cleanup (React / Next.js)
Always register plugins and ensure cleanup to prevent layout leaks during hot reloads or route changes:

```javascript
import { useEffect, useRef } from 'react';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export function PinnedShowcase() {
  const containerRef = useRef(null);

  useEffect(() => {
    // gsap.context handles automatic scoping and revert() cleanup!
    const ctx = gsap.context(() => {
      gsap.to('.animated-card', {
        scrollTrigger: {
          trigger: containerRef.current,
          start: 'top top',
          end: '+=1500',
          scrub: 1, // Smooth 1-second catchup scrub
          pin: true,
          anticipatePin: 1
        },
        y: -100,
        opacity: 1,
        stagger: 0.2
      });
    }, containerRef);

    return () => ctx.revert(); // Essential: destroys triggers on unmount
  }, []);

  return <section ref={containerRef} className="h-screen relative">...</section>;
}
```

### B. Horizontal Scroll Triggered by Vertical Scroll
```javascript
const sections = gsap.utils.toArray('.horizontal-panel');
gsap.to(sections, {
  xPercent: -100 * (sections.length - 1),
  ease: 'none',
  scrollTrigger: {
    trigger: '.horizontal-container',
    pin: true,
    scrub: 1,
    snap: 1 / (sections.length - 1),
    end: () => '+=' + document.querySelector('.horizontal-container').offsetWidth
  }
});
```

### C. Parallax Image Reveal
```javascript
gsap.fromTo('.parallax-img', 
  { yPercent: -15, scale: 1.1 },
  {
    yPercent: 15,
    scale: 1,
    ease: 'none',
    scrollTrigger: {
      trigger: '.parallax-wrapper',
      start: 'top bottom',
      end: 'bottom top',
      scrub: true
    }
  }
);
```

---

## 3. Framer Motion (Motion v12) Scroll Architecture

### A. Scroll Progress Bar (Spring Smoothed)
```tsx
import { motion, useScroll, useSpring } from 'framer-motion';

export function ScrollProgressBar() {
  const { scrollYProgress } = useScroll();
  // useSpring transforms raw jumpy scroll into silky liquid progress
  const scaleX = useSpring(scrollYProgress, {
    stiffness: 100,
    damping: 30,
    restDelta: 0.001
  });

  return (
    <motion.div
      className="fixed top-0 left-0 right-0 h-1 bg-[#00c853] origin-left z-50"
      style={{ scaleX }}
    />
  );
}
```

### B. Element-Bound Parallax & Fade-In
```tsx
import { useRef } from 'react';
import { motion, useScroll, useTransform } from 'framer-motion';

export function ParallaxFeatureCard({ title, description, image }) {
  const ref = useRef<HTMLDivElement>(null);
  const { scrollYProgress } = useScroll({
    target: ref,
    offset: ["start end", "end start"]
  });

  // Map progress (0 = entering bottom, 1 = leaving top)
  const y = useTransform(scrollYProgress, [0, 1], ["60px", "-60px"]);
  const opacity = useTransform(scrollYProgress, [0, 0.2, 0.8, 1], [0, 1, 1, 0]);

  return (
    <div ref={ref} className="relative min-h-[60vh] flex items-center justify-center">
      <motion.div style={{ y, opacity }} className="bg-white rounded-3xl p-8 shadow-xl">
        <h3 className="text-2xl font-black text-slate-900">{title}</h3>
        <p className="text-slate-600 mt-2">{description}</p>
      </motion.div>
    </div>
  );
}
```

### C. Triggered Viewport Reveal (`whileInView`)
```tsx
<motion.div
  initial={{ opacity: 0, y: 30 }}
  whileInView={{ opacity: 1, y: 0 }}
  viewport={{ once: true, margin: "-100px" }}
  transition={{ duration: 0.6, ease: [0.16, 1, 0.3, 1] }}
>
  Card Content
</motion.div>
```

---

## 4. Performance & Hardware Acceleration Laws

1. **Composite-Only Properties:**
   - ONLY animate `transform` (`x`, `y`, `scale`, `rotate`) and `opacity`.
   - NEVER animate layout geometry: `width`, `height`, `top`, `left`, `margin`, `padding`, or `border-width`. Animating these forces expensive browser reflows (layout thrashing) that drop frame rates below 60 FPS.
2. **`will-change` Discipline:**
   - Apply `will-change: transform` only to active animation containers; remove or do not apply globally to avoid GPU memory exhaustion.
3. **Respect Reduced Motion:**
   ```css
   @media (prefers-reduced-motion: reduce) {
     *, ::before, ::after {
       animation-duration: 0.01ms !important;
       transition-duration: 0.01ms !important;
       scroll-behavior: auto !important;
     }
   }
   ```
   In Framer Motion: use `useReducedMotion()` hook to fallback to instant opacity changes.


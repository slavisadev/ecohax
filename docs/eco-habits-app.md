# Eco Habits App — Concept Notes

## Idea

An app for following ecological guidelines in everyday life. Users start as beginners and level up by changing their habits and behaviour.

**Format:** a solo habit tracker with a public layer. Users can join discussions on specific topics, earn badges and progress through levels. Key features:

- Choosing a game-style character
- Customizing visuals and style
- Shareable everyday progress
- Score points earned per area
- Photo uploads to show advancements

---

## Areas of Everyday Ecology

Each area has a natural beginner → advanced path, which suits a leveling system.

### 1. Waste and recycling
- **Beginner:** separate plastic, paper and glass
- **Intermediate:** compost organic waste; refuse single-use items (bags, straws, coffee cups)
- **Advanced:** near-zero-waste habits, bulk buying, refill shops

### 2. Food
- **Beginner:** plan meals and cut food waste (easy to measure, saves money)
- **Intermediate:** seasonal and local food, meat-free days
- **Advanced:** mostly plant-based eating, growing some of your own food, preserving

### 3. Energy at home
- **Beginner:** turn off lights and standby devices, switch to LED bulbs
- **Intermediate:** lower heating by 1°C, wash at 30°C, air-dry laundry
- **Advanced:** better insulation, efficient appliances, heat pumps, solar, green electricity tariff

### 4. Water
- **Beginner:** shorter showers, turn the tap off while brushing
- **Intermediate:** fix leaks, use aerators, run full dishwasher loads
- **Advanced:** rainwater collection, greywater reuse

### 5. Mobility
- **Beginner:** walk or cycle trips under 2 km
- **Intermediate:** public transport, carpooling, smoother driving
- **Advanced:** car-free days, fewer flights, train instead of plane for regional trips

### 6. Consumption and stuff
- **Beginner:** 48-hour pause before non-essential purchases
- **Intermediate:** buy second-hand, repair, borrow or share
- **Advanced:** capsule wardrobe, long-lasting products, "buy nothing" month

### 7. Household chemicals and personal care
- **Beginner:** use less detergent, switch to eco-labelled cleaners
- **Intermediate:** DIY cleaners (vinegar, baking soda), solid soap and shampoo
- **Advanced:** low-plastic bathroom and kitchen

### 8. Digital footprint
Clean up cloud storage and email, stream at lower resolution, keep phones and laptops longer, recycle e-waste properly.

### 9. Nature and biodiversity
Plant for pollinators on a balcony or garden, avoid pesticides, join cleanups, use citizen science apps for bird or plant spotting.

### 10. Money and influence (advanced tier)
Green banking and pension choices, supporting local initiatives, influencing family, workplace and community. A good "master level", since impact scales beyond the individual.

### General mechanics notes
- **Quick wins first:** food waste, energy and mobility give visible savings (money, CO₂) that keep beginners motivated.
- **Habits over one-off tasks:** "7-day streak of no food waste" builds behaviour better than a single action.
- **Local context:** recycling infrastructure, deposit schemes and transport vary by country and city. For a Serbian launch, guidelines must reflect what is actually available (sorting options vary by municipality).
- **Household mode:** many habits are shared (food, energy, water), so family or flatmate challenges could boost engagement.

---

## Product Structure

### Character and customization
- Pick an archetype at the start (e.g. Gardener, Explorer, Maker, Guardian), each leaning toward certain areas with small XP bonuses in its specialty.
- The character's world evolves with progress: a barren balcony or room turns green, a polluted background clears up. Visual feedback is more motivating than a number and makes share images interesting.
- Cosmetics (outfits, backgrounds, frames, color themes) unlock via badges and levels. Later, paid cosmetics are a natural monetization path — never sell points.

### Progression and scoring
- **XP per area plus an overall level**, e.g. "Level 12 overall, Expert in Food, Beginner in Mobility". Encourages balance without forcing it.
- **Tiers per area:** Seedling → Sprout → Sapling → Tree → Forest.
- **Points formula:** base points × difficulty tier × streak multiplier, plus a proof bonus. Start simple, tune with real data.
- **Effort vs. impact:** pure CO₂ scoring makes some areas dominate. Points reward consistent effort; a separate impact estimate (kg CO₂, liters, money saved) gives meaning.

### Badges
- Milestones (first compost, 100 bike km)
- Streaks (30 days no food waste)
- Area mastery
- Community (helpful answers, first discussion post)
- Seasonal / limited (Plastic-Free July, Earth Day) — good for re-engagement

### Photo proof
- Optional but rewarded (e.g. +50% points), not required.
- Community validation: other users "confirm" posts and earn points for it.
- Later: AI check for stock images and duplicates (perceptual hashing).
- Strip EXIF/GPS data on upload — public profiles plus home photos are a real privacy risk.

### Sharing
- Auto-generated share cards: character, level, streak, "this month saved X kg CO₂". Free marketing, so make them look good.
- Public profile page with per-item privacy toggles.
- Weekly or monthly recap card (Spotify Wrapped style).

### Discussions
- Topic boards per area, plus threads attached to specific challenges.
- Optionally unlock posting at level 2–3 to cut spam.
- Moderation from day one: reporting, and mod tools for trusted higher-level users.

---

## MVP Scope

**v1**
1. Character choice with a basic evolving visual
2. 3–4 areas with leveled habits and challenges
3. Points, levels, streaks, ~15 badges
4. Photo upload with share cards
5. Public profile

**v2**
- Discussions
- Community validation
- Cosmetics shop

## Tech Notes
- Laravel fits well.
- Queued jobs for image processing and share card generation.
- Points ledger table (append-only events rather than a single score column), so scores can be recalculated when scoring is rebalanced.

## Open Next Steps
- Product spec document
- Data model for the progression and points system

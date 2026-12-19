# SKILL: UI/UX ENGINEERING

## Mission
Create a professional, calm, minimal, trustworthy interface for a student managing important internship attendance records.

## Design direction
- Professional and modern, not overly decorative.
- Strong hierarchy around rendered hours and progress.
- Consistent spacing, typography, radii, and component behavior.
- Restrained color palette with semantic status colors.
- Light and dark themes if included in scope.
- Avoid excessive gradients, glass effects, icon containers, oversized cards, and decorative charts.
- Prioritize readability and quick completion of Time In/Out actions.

## Main dashboard hierarchy
1. Current duty status and primary action.
2. Required, rendered, and remaining hours.
3. Progress visualization.
4. Recent attendance.
5. Upcoming schedule and useful activity.

## Interaction requirements
- Confirm destructive or consequential actions.
- Clearly distinguish active, completed, incomplete, pending, approved, and rejected records.
- Never communicate approval or verification through color alone.
- Provide accessible labels and keyboard focus.
- Use clear date/time formats and show timezone context where needed.
- Avoid ambiguous labels such as “Hours” when the value could mean elapsed, net rendered, regular, or overtime hours.

## Responsive requirements
- Design mobile-first.
- Ensure primary attendance actions are easy to reach.
- Convert wide tables into responsive cards or controlled horizontal scrolling.
- Make calendar interactions usable on small screens.
- Avoid clipped modals and fixed elements that cover important content.

## Content and feedback
- Use concise, understandable language.
- Explain why an action is unavailable.
- Provide actionable validation messages.
- Include loading, empty, success, and error states.
- Do not use placeholder metrics in production UI.

## Acceptance criteria
The interface is visually consistent, accessible, responsive, and makes attendance status and hour totals understandable without ambiguity.

# DCP Cloud — DiGiPL Design System integration

## Public surfaces
- Home: world-map hero, primary/secondary buttons, feature cards, cloud/local boundary, architecture illustration, capability grid, integration status and FAQ.
- About: platform principles, architecture diagram, pairing workflow and truthful integration status.
- Overview: seven-slide scroll-snap web presentation for partners and developers.
- Contact: responsive form, contact details, success/error states and touch-sized controls.
- Admin: design-system navigation, panels, badges/chips, form fields and responsive tables.

## Component usage
- `digipl-btn` variants for primary, secondary and ghost actions.
- `dcp-panel`, `dcp-feature-card`, `dcp-chip` for grouped information and status.
- Native `details/summary` for accessible FAQ disclosure.
- Standard form controls with labels, required state and keyboard focus.
- DiGiPL design tokens and theme variables for color, surfaces, borders and spacing.

## Quality checks
- DCP World Hero demo now declares canonical, robots, Open Graph title/description, Twitter card and the DiGiPL quality stylesheet.
- Run `python3 tools/lint_design_system.py` from the DiGiPL-DS root.
- Run the Cloud Portal PHP lint and contract suite after any public view or CSS change.
- Test at 320px, 360px, 390px and 430px widths, plus desktop, light/dark and RTL/LTR.

// The pieces of the customer's screens (docs/DESIGN.md, "Mijoz ilovasining ko'rinishi"). Staff screens do not use them.
//
//   page:            <PageHeader back title=… /> (components/ui), side padding px-5, BAND between its parts
//   main action:     useMainButton({ text, amount, onClick }) → the dock draws it above the tabs and the keyboard;
//                    without the dock, or with more than one control there: <ActionBar><ShopButton kind="main" …/></ActionBar>
//   everything else: below
export { ShopButton, type ShopButtonProps } from './ShopButton';
export { RoundButton, type RoundButtonProps } from './RoundButton';
export { ActionBar } from './ActionBar';
export { Chip, ChoiceRow, ChoiceTile, Segmented } from './Choices';
export { ListRow } from './ListRow';
export { NightCard, NightNotice, SoftNotice, SunNotice } from './Notices';
export { SelectRow } from './SelectRow';
export { TextField } from './TextField';
export { BAND, choiceClasses, shopButtonClasses, softFieldClass, type ShopButtonKind, type ShopButtonSize } from './classes';
export { QuantityStepper } from '../catalog/QuantityStepper';
export { ShopSection } from './ShopSection';

import { fireEvent, render, screen } from '@testing-library/react';
import { Bell } from 'lucide-react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import { ActionBar, Chip, ChoiceRow, ChoiceTile, ListRow, RoundButton, Segmented, SelectRow, ShopButton, SunNotice, TextField } from '.';

describe('ShopButton', () => {
  it('has the size white words on orange need, and the sum beside them', () => {
    render(<ShopButton kind="main" amount="82 000 so'm">Buyurtma berish</ShopButton>);
    // 19px / 800: docs/DESIGN.md, the owner's decision of 31.12.2026
    expect(screen.getByRole('button', { name: /Buyurtma berish.*82 000/ })).toHaveClass('bg-action', 'text-on-action', 'text-main', 'font-extrabold', 'min-h-14');
  });

  it('cannot be pressed while busy', () => {
    const onClick = vi.fn();
    render(<ShopButton loading onClick={onClick}>Saqlash</ShopButton>);
    const button = screen.getByRole('button', { name: 'Saqlash' });
    fireEvent.click(button);
    expect(button).toHaveAttribute('aria-busy', 'true');
    expect(onClick).not.toHaveBeenCalled();
  });
});

describe('choices', () => {
  it('say what is taken, by name', () => {
    const onChange = vi.fn();
    render(
      <>
        <ChoiceTile type="radio" name="size" checked title="Porsiya" note="38 000 so'm" onChange={onChange} />
        <ChoiceTile type="radio" name="size" checked={false} title="Yarim porsiya" note="24 000 so'm" onChange={onChange} />
        <ChoiceRow type="checkbox" checked={false} title="Pishloq" value="+5 000 so'm" onChange={onChange} />
        <Chip selected onClick={onChange}>Achchiq</Chip>
      </>,
    );
    expect(screen.getByRole('radio', { name: /^Porsiya/ })).toBeChecked();
    expect(screen.getByRole('radio', { name: /^Yarim porsiya/ })).not.toBeChecked();
    fireEvent.click(screen.getByRole('checkbox', { name: /Pishloq/ }));
    expect(onChange).toHaveBeenCalledWith(true);
    expect(screen.getByRole('button', { name: 'Achchiq', pressed: true })).toBeInTheDocument();
  });

  it('do not choose again what is chosen', () => {
    const onChange = vi.fn();
    render(<Segmented label="Qanday olasiz" value="delivery" onChange={onChange} segments={[{ value: 'delivery', label: 'Yetkazib berish' }, { value: 'pickup', label: 'Olib ketish' }]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Yetkazib berish', pressed: true }));
    expect(onChange).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Olib ketish', pressed: false }));
    expect(onChange).toHaveBeenCalledWith('pickup');
  });

  it('say why a way is off, take none, and tell a press on the taken one where that is asked for', () => {
    const onChange = vi.fn();
    const segments = [{ value: 'delivery', label: 'Yetkazib berish', disabled: true, note: "Hozir yo'q" }, { value: 'pickup', label: 'Olib ketish' }];
    const { rerender } = render(<Segmented label="Qanday olasiz" value={null} onChange={onChange} segments={segments} />);
    expect(screen.getByRole('button', { name: /^Yetkazib berish/ })).toBeDisabled();
    expect(screen.getByText("Hozir yo'q")).toBeInTheDocument();
    expect(screen.queryByRole('button', { pressed: true })).not.toBeInTheDocument();
    rerender(<Segmented reselect label="Qanday olasiz" value="pickup" onChange={onChange} segments={segments} />);
    fireEvent.click(screen.getByRole('button', { name: 'Olib ketish', pressed: true }));
    expect(onChange).toHaveBeenCalledWith('pickup');
  });
});

describe('ListRow', () => {
  it('is a link, a button or only a line', () => {
    const onClick = vi.fn();
    render(
      <MemoryRouter>
        <ListRow icon={Bell} title="Bildirishnomalar" to="/notifications" />
        <ListRow title="Til" value="O'zbekcha" onClick={onClick} />
        <ListRow title="Naqd pul" note="To'lov usuli" />
      </MemoryRouter>,
    );
    expect(screen.getByRole('link', { name: 'Bildirishnomalar' })).toHaveAttribute('href', '/notifications');
    fireEvent.click(screen.getByRole('button', { name: /Til/ }));
    expect(onClick).toHaveBeenCalledTimes(1);
    expect(screen.getAllByRole('button')).toHaveLength(1);
  });
});

describe('SelectRow', () => {
  it('is one choice by name, with the words of its own in the row', () => {
    const onChange = vi.fn();
    render(
      <SelectRow icon={Bell} label="Filialni tanlang" title="Chilonzor filiali" note="Bunyodkor 5" value={5} onChange={onChange}>
        <option value={5}>Chilonzor</option>
        <option value={6}>Yunusobod</option>
      </SelectRow>,
    );
    expect(screen.getByText('Bunyodkor 5')).toBeInTheDocument();
    fireEvent.change(screen.getByRole('combobox', { name: 'Filialni tanlang' }), { target: { value: '6' } });
    expect(onChange).toHaveBeenCalledWith('6');
  });
});

describe('the rest', () => {
  it('names an icon, a field and its error, and says a notice', () => {
    render(
      <>
        <RoundButton icon={Bell} label="Bildirishnomalar" tone="soft" />
        <TextField label="Telefon raqamingiz" prefix="+998" error="Raqam to'liq emas" inputMode="tel" />
        <SunNotice role="status" title="Manti tugadi">Uni olib tashlang</SunNotice>
        <ActionBar><ShopButton kind="main">Davom etish</ShopButton></ActionBar>
      </>,
    );
    expect(screen.getByRole('button', { name: 'Bildirishnomalar' })).toHaveClass('size-11');
    expect(screen.getByRole('textbox', { name: 'Telefon raqamingiz' })).toHaveAccessibleDescription("Raqam to'liq emas");
    expect(screen.getByRole('status')).toHaveTextContent('Manti tugadi');
    expect(screen.getByTestId('action-bar')).toContainElement(screen.getByRole('button', { name: 'Davom etish' }));
  });
});

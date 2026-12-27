import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { AddressText } from './AddressText';

const whole = (text: string) => {
  const { container } = render(<AddressText>{text}</AddressText>);
  expect(container.textContent).toBe(text); // what is copied and read aloud is the address as it was written
  return [...container.querySelectorAll('.whitespace-nowrap')].map((part) => part.textContent);
};

describe('AddressText', () => {
  it('keeps a number and the word tied to it together', () => {
    expect(whole("Toshkent, Bunyodkor ko'chasi, 5-uy")).toEqual(['5-uy']);
    expect(whole('Chilonzor 9-kvartal, 12A-uy, 45-xonadon')).toEqual(['9-kvartal', '12A-uy', '45-xonadon']);
    expect(whole('ул. Навои, 3-й проезд')).toEqual(['3-й']);
  });

  it('leaves everything else to break as it does', () => {
    expect(whole('Navoiy 5, Yakkasaroy')).toEqual([]);
    expect(whole('Shota-Rustaveli, 12')).toEqual([]);
    expect(whole('+998-90-123')).toEqual([]);
    // Too long to be kept whole on a narrow screen
    expect(whole(`5-${'a'.repeat(60)}`)).toEqual([]);
    expect(whole('')).toEqual([]);
  });
});

import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { cardToProduct } from '../../lib/marketplace';
import { normalizeUser } from '../../lib/user';
import { useAuthStore } from '../../store/authStore';
import { makeUser } from '../../test/factories';
import type { ProductCardItem } from '../../types';
import { StoreLogo } from '../catalog/StoreLogo';
import HeroPromoSlider from '../HeroPromoSlider';
import { MemoryRouter } from 'react-router-dom';
import { ProductImage } from './ProductImage';

// C1-W4: pictures on a slow network. The server makes small variants of a dish's and a category's picture
// (`image_thumb_urls` {sm: 160 px, md: 480 px}, backend/config/menu.php; null until they are made).

const THUMBS = { sm: 'https://cdn.test/thumbs/a-sm.webp', md: 'https://cdn.test/thumbs/a-md.webp' };
const URL_FULL = 'https://cdn.test/a.webp';
const image = () => document.querySelector('img');

describe('ProductImage', () => {
  it('is decoded off the main thread and loaded when it comes near', () => {
    render(<ProductImage src={URL_FULL} className="size-20" />);
    expect(image()).toHaveAttribute('decoding', 'async');
    expect(image()).toHaveAttribute('loading', 'lazy');
  });

  it('is a quiet skeleton until the picture is there', () => {
    render(<ProductImage src={URL_FULL} className="size-20" />);
    expect(image()).toHaveClass('motion-safe:animate-pulse', 'bg-surface-2', 'size-20');
    fireEvent.load(image()!);
    expect(image()).not.toHaveClass('motion-safe:animate-pulse');
    expect(image()).toHaveClass('bg-surface-2', 'size-20');
  });

  it('offers the small variants the server made, and how wide the picture is shown', () => {
    render(<ProductImage src={URL_FULL} thumbs={THUMBS} sizes="80px" />);
    expect(image()).toHaveAttribute('srcset', `${THUMBS.sm} 160w, ${THUMBS.md} 480w`);
    expect(image()).toHaveAttribute('sizes', '80px');
    expect(image()).toHaveAttribute('src', URL_FULL);
  });

  it.each([[null], [undefined], [{}], [[] as unknown as Record<string, string>], [{ sm: '' }]])('without variants (%o) it is the picture itself', (thumbs) => {
    render(<ProductImage src={URL_FULL} thumbs={thumbs} sizes="80px" />);
    expect(image()).not.toHaveAttribute('srcset');
    expect(image()).toHaveAttribute('src', URL_FULL);
  });

  it('a variant that does not load gives way to the picture, and that one to the icon', () => {
    render(<ProductImage src={URL_FULL} thumbs={THUMBS} sizes="80px" />);
    fireEvent.error(image()!);
    expect(image()).not.toHaveAttribute('srcset');
    expect(image()).toHaveAttribute('src', URL_FULL);
    fireEvent.error(image()!);
    expect(image()).toBeNull();
    expect(screen.getByTestId('product-image-placeholder')).toBeInTheDocument();
  });

  it('a dish without a real picture shows the icon at once', () => {
    render(<ProductImage src="https://ui-avatars.com/api/?name=L" thumbs={THUMBS} />);
    expect(screen.getByTestId('product-image-placeholder')).toBeInTheDocument();
  });

  it('a customer sees a plain fork and knife there, the staff their crossed ones', () => {
    const { unmount } = render(<ProductImage src={null} />);
    const plain = screen.getByTestId('product-image-placeholder').innerHTML;
    unmount();
    useAuthStore.setState({ user: normalizeUser(makeUser({ role: 'owner' })) });
    render(<ProductImage src={null} />);
    expect(plain).toContain('lucide-utensils ');
    expect(screen.getByTestId('product-image-placeholder').innerHTML).toContain('lucide-utensils-crossed');
    useAuthStore.setState({ user: null });
  });
});

it('a feed card hands its variants on to the product card', () => {
  const card = { id: 1, name: 'Lavash', image_url: URL_FULL, image_thumb_urls: THUMBS, variant: null } as unknown as ProductCardItem;
  expect(cardToProduct(card).image_thumb_urls).toEqual(THUMBS);
});

it('logos and banners are decoded off the main thread too', () => {
  render(<StoreLogo name="Evos" logoUrl={URL_FULL} />);
  expect(image()).toHaveAttribute('decoding', 'async');
  document.body.innerHTML = '';
  render(<MemoryRouter><HeroPromoSlider promos={[{ id: 1, title: 'A', image_url: URL_FULL, store_uuid: null, product_id: null }]} /></MemoryRouter>);
  expect(image()).toHaveAttribute('decoding', 'async');
});

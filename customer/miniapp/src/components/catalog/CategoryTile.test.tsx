import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { CategoryTile } from './CategoryTile';

const tile = (name: string, image_url: string | null = null) => render(<CategoryTile category={{ name, image_url }} />).container;

describe('CategoryTile', () => {
  it.each([
    ['Milliy taomlar', 'category-national', 'bg-plate'],
    ['Кебабы', 'category-kebab', 'bg-plate-kebab'],
    ['Fast food', 'category-burger', 'bg-plate-burger'],
    ['Pitsa', 'category-pizza', 'bg-plate-pizza'],
    ['Desserts', 'category-cake', 'bg-plate-cake'],
  ])('%s has its own picture on its ground', (name, picture, ground) => {
    const image = tile(name).querySelector('img');
    expect(image?.getAttribute('src')).toContain(picture);
    expect(screen.getByTestId('category-drawing')).toHaveClass(ground);
  });

  it('a category without a picture of its own has an icon', () => {
    const container = tile('Boshqa');
    expect(container.querySelector('img')).toBeNull();
    expect(container.querySelector('svg')).not.toBeNull();
  });

  it("the server's picture comes first, and ours stands in when it does not load", () => {
    const container = tile('Pitsa', 'https://cdn.example.com/pizza.jpg');
    expect(screen.queryByTestId('category-drawing')).toBeNull();
    fireEvent.error(container.querySelector('img')!);
    expect(screen.getByTestId('category-drawing')).toBeInTheDocument();
  });
});

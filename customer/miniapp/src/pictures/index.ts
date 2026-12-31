// The app's own pictures: the ONE place where a drawn picture is given to a category or to a state of a screen.
//
// To add one: put a small .webp into this folder (cut out on a transparent ground; about twice the size it is shown at:
// 200px wide for a category, 480px for a state), import it and name it below. What has none keeps its drawn icon.
// A picture the restaurant or the server gives always comes first.
import { CakeSlice, CupSoda, Flame, Hamburger, Pizza, Salad, Soup, type LucideIcon } from 'lucide-react';
import burger from './category-burger.webp';
import cake from './category-cake.webp';
import kebab from './category-kebab.webp';
import national from './category-national.webp';
import pizza from './category-pizza.webp';
import emptyBag from './empty-bag.webp';
import plate from './plate.webp';
import scooter from './scooter.webp';
import storefront from './storefront.webp';

export interface CategoryPicture {
  // Undefined: not made yet, the icon stands on the same ground
  src?: string;
  icon: LucideIcon;
  // The tile's ground (index.css); undefined: the common one
  ground?: string;
  // The words of a category's name (any language, lower case) that this picture is for
  words: RegExp;
}

export const CATEGORY_PICTURES: readonly CategoryPicture[] = [
  { src: national, icon: Soup, words: /milliy|osh\b|palov|plov|национ|узбек|плов|national|uzbek/ },
  { src: kebab, ground: 'bg-plate-kebab', icon: Flame, words: /kabob|shashlik|grill|кебаб|шашлык|гриль|kebab|barbecue|bbq/ },
  { src: burger, ground: 'bg-plate-burger', icon: Hamburger, words: /fast|burger|lavash|hot[- ]?dog|фаст|бургер|лаваш|хот[- ]?дог/ },
  { src: pizza, ground: 'bg-plate-pizza', icon: Pizza, words: /pits|пицц|pizza/ },
  { src: cake, ground: 'bg-plate-cake', icon: CakeSlice, words: /shirin|tort|desert|сладк|десерт|торт|dessert|sweet|cake/ },
  { icon: CupSoda, words: /ichimlik|choy|qahva|напит|чай|кофе|drink|tea\b|coffee/ },
  { icon: Salad, words: /salat|салат|salad/ },
  { icon: Soup, words: /sho'rva|suyuq|суп|soup/ },
];

// The states of a screen, and the plates that stand on the sun-yellow ground
export const PICTURES = {
  plate, // the default banner, the top of the sign-in
  noStores: storefront,
  onTheWay: scooter,
  emptyCart: emptyBag,
};

export const categoryPicture = (name: string): CategoryPicture | undefined => CATEGORY_PICTURES.find(({ words }) => words.test(name.toLowerCase()));

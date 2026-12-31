// The app's own pictures: the ONE place where a drawn picture is given to a category or to a state of a screen.
//
// To add one: put a small .webp into this folder (cut out on a transparent ground; about twice the size it is shown at:
// 160px wide for a category, 480px for a state), import it and name it below. What has none keeps its drawn icon.
// A picture the restaurant or the server gives always comes first.
import national from './category-national.webp';
import plate from './plate.webp';
import scooter from './scooter.webp';
import storefront from './storefront.webp';

export interface CategoryPicture {
  // Undefined: not made yet, the category's icon stands on the same ground
  src?: string;
  // The words of a category's name (any language, lower case) that this picture is for
  words: RegExp;
}

export const CATEGORY_PICTURES: readonly CategoryPicture[] = [
  { src: national, words: /milliy|osh\b|palov|plov|национ|узбек|плов|national|uzbek/ },
  { words: /kabob|shashlik|grill|кебаб|шашлык|гриль|kebab|barbecue|bbq/ },
  { words: /fast|burger|lavash|hot[- ]?dog|фаст|бургер|лаваш|хот[- ]?дог/ },
  { words: /pits|пицц|pizza/ },
  { words: /shirin|tort|desert|сладк|десерт|торт|dessert|sweet|cake/ },
];

// The states of a screen, and the plates that stand on the sun-yellow ground
export const PICTURES: { plate: string; noStores: string; onTheWay: string; emptyCart?: string } = {
  plate, // the default banner, the top of the sign-in
  noStores: storefront,
  onTheWay: scooter,
  emptyCart: undefined, // the empty delivery bag, when it is made
};

export const categoryPicture = (name: string): string | undefined => CATEGORY_PICTURES.find(({ words }) => words.test(name.toLowerCase()))?.src;

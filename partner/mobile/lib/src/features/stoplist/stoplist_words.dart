import 'package:partner_data/partner_data.dart';

/// Letters as they are looked for: small ones, and one apostrophe for all that a phone's keyboard may give
/// ("o'", "oʻ", "o‘").
String searchable(String text) =>
    text.toLowerCase().replaceAll(RegExp('[ʻʼ‘’`´]'), "'").trim();

/// Every word that was typed is in one of [names].
bool matches(String typed, Iterable<String> names) {
  final String all = names.map(searchable).join(' ');
  return searchable(typed).split(RegExp(r'\s+')).every(all.contains);
}

/// How a dish or a size stands on the branch, from the stop-list and the menu's settings.
class SaleState {
  const SaleState({
    this.stops = const <StopEntry>[],
    this.hidden,
    this.causes = const <StopEntry>[],
  });

  /// A dish of one size may be stopped as the dish or as its size: both are the same to the person.
  factory SaleState.ofDish(StopListRepository list, MenuDish dish) {
    final MenuVariant? only = dish.variants.length == 1
        ? dish.variants.single
        : null;
    return SaleState(
      stops: <StopEntry>[
        ?list.stopOf(StopSubject.product, dish.id),
        if (only != null) ?list.stopOf(StopSubject.variant, only.id),
      ],
      hidden: only != null && !only.isActive ? only : null,
      causes: list.causesOf(dish.id),
    );
  }

  factory SaleState.ofSize(
    StopListRepository list,
    MenuDish dish,
    MenuVariant size,
  ) => SaleState(
    stops: <StopEntry>[?list.stopOf(StopSubject.variant, size.id)],
    hidden: size.isActive ? null : size,
    causes: list.causesOf(dish.id),
  );

  /// Its own entries: these can be taken off here.
  final List<StopEntry> stops;

  /// What else is stopped that it cannot be sold without: an ingredient, a required extra, a part of the set.
  final List<StopEntry> causes;

  /// Switched off in the menu's settings.
  final MenuVariant? hidden;

  bool get isOn => stops.isEmpty && hidden == null && causes.isEmpty;

  /// Off, and nothing about it can be switched on here.
  bool get isStuck => stops.isEmpty && hidden == null && causes.isNotEmpty;
}

/// The name of what an entry is about, a size with its dish.
String stopName(StopEntry e, List<MenuDish> menu) {
  if (e.type == StopSubject.variant) {
    for (final MenuDish d in menu) {
      if (d.variants.any((MenuVariant v) => v.id == e.subjectId)) {
        return d.variants.length == 1 ? d.name : '${d.name} · ${e.name}';
      }
    }
  }
  return e.name;
}

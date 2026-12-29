import 'json.dart';

/// What a stop is about.
enum StopSubject {
  product('product'),
  variant('variant'),
  modifier('modifier'),
  ingredient('ingredient'),
  unknown('');

  const StopSubject(this.code);
  final String code;

  static StopSubject parse(Object? raw) => values.firstWhere(
    (StopSubject s) => s != unknown && s.code == raw,
    orElse: () => unknown,
  );
}

/// An entry of a branch's stop-list, whoever put it there: this app, the panel, the till, the system.
class StopEntry {
  const StopEntry({
    required this.id,
    required this.branchId,
    required this.type,
    required this.subjectId,
    required this.name,
    required this.reason,
    required this.until,
    required this.by,
    required this.createdAt,
    this.closes = const <int>[],
  });

  static StopEntry? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final int? id = intOf(j?['id']);
    if (j == null || id == null) return null;
    return StopEntry(
      id: id,
      branchId: intOf(j['branch_id']) ?? 0,
      type: StopSubject.parse(j['type']),
      subjectId: intOf(j['subject_id']) ?? 0,
      name: stringOf(j['name']) ?? '',
      reason: stringOf(j['reason']),
      until: timeOf(j['until']),
      by: stringOf(j['created_by_name']),
      createdAt: timeOf(j['created_at']),
      closes: List<int>.unmodifiable(switch (jsonOf(j['closes'])?['products']) {
        final List<Object?> ids => ids.map(intOf).nonNulls,
        _ => const <int>[],
      }),
    );
  }

  final int id;
  final int branchId;
  final StopSubject type;
  final int subjectId;

  /// Of the dish, the size or the extra; a size has its own name only ("Katta").
  final String name;
  final String? reason;

  /// It ends by itself then; `null`: until somebody takes it off.
  final DateTime? until;

  /// Who put it there; `null`: the system, or somebody of Rizqim.
  final String? by;
  final DateTime? createdAt;

  /// The dishes that cannot be sold because of it, in every size, besides the one it is about: those that need the
  /// stopped ingredient, those left without a required choice, the sets made of them. They have no entry of their own.
  final List<int> closes;
}

/// A size of a dish as the branch has it.
class MenuVariant {
  const MenuVariant({
    required this.id,
    required this.name,
    required this.isActive,
    required this.hiddenReason,
    required this.sortOrder,
  });

  factory MenuVariant.fromJson(Json j) => MenuVariant(
    id: intOf(j['variant_id']) ?? 0,
    name: stringOf(j['name']) ?? '',
    isActive: boolOf(j['is_active'], orElse: true),
    hiddenReason: stringOf(j['hidden_reason']),
    sortOrder: intOf(j['sort_order']) ?? 0,
  );

  final int id;
  final String name;

  /// `false`: switched off for this branch in the menu's settings, beside the stop-list.
  final bool isActive;
  final String? hiddenReason;

  /// Goes back with every change: the server puts 0 when it is not told.
  final int sortOrder;
}

/// A dish of the store and its sizes (`GET /owner/branch-variants`).
class MenuDish {
  const MenuDish({
    required this.id,
    required this.name,
    required this.batchTracked,
    required this.variants,
  });

  static MenuDish? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final int? id = intOf(j?['product_id']);
    if (j == null || id == null) return null;
    return MenuDish(
      id: id,
      name: stringOf(j['name']) ?? '',
      batchTracked: boolOf(j['batch_tracked']),
      variants: List<MenuVariant>.unmodifiable(<MenuVariant>[
        for (final Json v in jsonListOf(j['variants'])) MenuVariant.fromJson(v),
      ]),
    );
  }

  final int id;
  final String name;

  /// Sold from a batch (a cauldron): with nothing left of it the dish is sold out, and neither route tells that.
  final bool batchTracked;
  final List<MenuVariant> variants;

  /// With the size [id] switched on.
  MenuDish withShown(int id) => MenuDish(
    id: this.id,
    name: name,
    batchTracked: batchTracked,
    variants: List<MenuVariant>.unmodifiable(<MenuVariant>[
      for (final MenuVariant v in variants)
        v.id != id
            ? v
            : MenuVariant(
                id: v.id,
                name: v.name,
                isActive: true,
                hiddenReason: null,
                sortOrder: v.sortOrder,
              ),
    ]),
  );
}

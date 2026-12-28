/// Audit F7: one unanswered request, as `LostRequest` keeps it.
class LostRequestEntry {
  const LostRequestEntry({
    required this.signature,
    required this.key,
    this.token,
  });

  final String signature;
  final String key;
  final String? token;
}

/// Audit F7: unanswered money requests kept for the run of the app, by scope (a bill's payment:
/// `LostRequest.billPayScope`). In memory only: an `Idempotency-Key` and a manager's approval token are never
/// written to the disk. At most [keep] entries (the oldest goes).
class LostRequestMemory {
  static const int keep = 100;

  final Map<String, LostRequestEntry> _entries = <String, LostRequestEntry>{};

  int get length => _entries.length;

  LostRequestEntry? entry(String scope) => _entries[scope];

  /// The scopes with an unanswered request (K2-P: a courier who is no longer on the list is still shown).
  Iterable<String> get scopes => _entries.keys;

  void remove(String scope) => _entries.remove(scope);

  void put(String scope, LostRequestEntry entry) {
    _entries.remove(scope);
    _entries[scope] = entry;
    while (_entries.length > keep) {
      _entries.remove(_entries.keys.first);
    }
  }

  /// Another staff member or terminal: nothing of the one before is sent again.
  void clear() => _entries.clear();

  Object? _owner;

  /// The person signed in at the till now (`null`: the terminal was unpaired). The server scopes an
  /// `Idempotency-Key` by the actor, so an entry is only ever sent again by the person who made it: when the
  /// person changes the memory is emptied; the same person back after a lock keeps theirs.
  void ownedBy(Object? staffId) {
    if (staffId == null || (_owner != null && _owner != staffId)) clear();
    _owner = staffId;
  }
}

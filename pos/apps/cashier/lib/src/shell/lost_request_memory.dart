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
}

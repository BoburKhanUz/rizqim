import 'package:pos_core/pos_core.dart';

/// Cash handed over for a payment: the sum paid and what the guest gave.
typedef CashGiven = ({PosMoney amount, PosMoney given});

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
/// `LostRequest.billPayScope`; a banquet's or a booking's cash payout: `CashPayout`). In memory only: an
/// `Idempotency-Key` and a manager's approval token are never written to the disk. At most [keep] entries (the oldest
/// goes).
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

  /// The cash of the payments sent for a scope whose result this till has not told, by the request's signature. Kept
  /// apart from [entry]: that one goes when another sum is tried, though the server may have taken the first.
  final Map<String, Map<String, List<CashGiven>>> _cash =
      <String, Map<String, List<CashGiven>>>{};

  List<CashGiven> cashUntold(String scope) => <CashGiven>[
    for (final List<CashGiven> c in _cash[scope]?.values ?? const []) ...c,
  ];

  /// A payment goes out: until it is answered it may have been taken, and its change is told by nobody. `false`: the
  /// same payment was sent before and went unanswered.
  bool cashSent(String scope, String signature, List<CashGiven> cash) {
    if (cash.isEmpty) return true;
    final Map<String, List<CashGiven>> sent =
        _cash.remove(scope) ?? <String, List<CashGiven>>{};
    final bool first = !sent.containsKey(signature);
    sent[signature] = cash;
    _cash[scope] = sent;
    while (_cash.length > keep) {
      _cash.remove(_cash.keys.first);
    }
    return first;
  }

  /// The server refused that request: nothing was taken with it. Only for one sent for the first time ([cashSent]): a
  /// refusal of a repeat says nothing of the send before it, which may have been taken.
  void cashRefused(String scope, String signature) =>
      _cash[scope]?.remove(signature);

  /// The change is told.
  void cashTold(String scope) => _cash.remove(scope);

  /// Another staff member or terminal: nothing of the one before is sent again.
  void clear() {
    _entries.clear();
    _cash.clear();
  }

  Object? _owner;

  /// The person signed in at the till now (`null`: the terminal was unpaired). The server scopes an
  /// `Idempotency-Key` by the actor, so an entry is only ever sent again by the person who made it: when the
  /// person changes the memory is emptied; the same person back after a lock keeps theirs.
  void ownedBy(Object? staffId) {
    if (staffId == null || (_owner != null && _owner != staffId)) clear();
    _owner = staffId;
  }
}

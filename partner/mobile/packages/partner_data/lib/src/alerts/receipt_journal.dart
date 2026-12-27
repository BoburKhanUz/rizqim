import 'alert_models.dart';
import 'time_fix.dart';

/// One line of the receipt journal the Kotlin alert module writes for every alert push
/// (`android/.../alert/ReceiptLog.kt`):
/// `R;receivedAt;sinceBoot;boot;event;alertId;seq;outcome;shown;audible;priority;originalPriority;dnd;front;path;v2;flutter;sentAt;source;.`
class Receipt {
  const Receipt({
    required this.receivedAt,
    required this.sinceBoot,
    required this.boot,
    required this.audible,
    required this.event,
    required this.alertId,
    required this.seq,
    required this.outcome,
    required this.shown,
    required this.priority,
    required this.originalPriority,
    required this.dnd,
    required this.front,
    required this.path,
    required this.v2,
    required this.flutter,
    required this.sentAt,
    required this.source,
  });

  /// The phone's wall clock when the push arrived: what the user or the network set it to. Never a measure by
  /// itself ([TimeFix] turns [sinceBoot] into the server's time).
  final DateTime receivedAt;

  /// Milliseconds since the phone started (sleep included) when the push arrived, and which start that was.
  final int sinceBoot;
  final String boot;

  /// `ring`, `stop`, `test`, `bad`, `unknown`.
  final String event;
  final String alertId;
  final int seq;

  /// `rang` (shown and audible), `inaudible`, `blocked`, `v2_pending` (a `v2_playing` note says whether it was
  /// heard), `silent_dnd`, `silent_front`, `silent_call`, `duplicate`, `stopped`, `muted`, `replaced`, `bad`,
  /// `unknown`, `error`.
  final String outcome;
  final bool shown;

  /// The V1 notification could be heard when it was posted.
  final bool audible;
  final String priority;
  final String originalPriority;
  final bool dnd;
  final bool front;

  /// `alarm` or `plain`.
  final String path;

  /// 0 the fallback service was not asked for, 1 started, 2 refused.
  final int v2;

  /// The Flutter engine's library was loaded in the process that handled the push.
  final bool flutter;

  /// The server's `sent_at`; `null` when the push had none (or one that is not a time).
  final DateTime? sentAt;

  /// `fcm`, or `local` for a ring the field-test screen made on the phone.
  final String source;

  bool get isFcm => source == 'fcm';

  /// FCM delivered it below the priority it was sent with (deprioritisation).
  bool get downgraded => originalPriority == 'high' && priority != 'high';

  /// What the server takes of it; `null` for anything but a real ring of a real alert. With a [fix] that covers
  /// this receipt the time is the server's own ([ReceiptItem.corrected]); otherwise the phone's wall clock, said
  /// as such.
  ReceiptItem? toItem({TimeFix? fix}) {
    final int? id = int.tryParse(alertId);
    if (!isFcm || event != 'ring' || id == null || seq <= 0) return null;
    final DateTime? fixed = fix?.at(this);
    return ReceiptItem(
      alertId: id,
      seq: seq,
      receivedAt: fixed ?? receivedAt,
      corrected: fixed != null,
      shown: shown,
      priority: priority,
      dnd: dnd,
    );
  }
}

/// A note the alert module wrote after a receipt, `N;t;sinceBoot;boot;note;alertId;seq;.`: `v2_playing` (the
/// fallback's player really plays), `v2_volume0`, `v2_silenced`, `v2_in_call`, `v2_refused`, `v2_failed`,
/// `v2_timeout`; `seen_unwritable` belongs to no alert.
class ReceiptNote {
  const ReceiptNote({
    required this.at,
    required this.sinceBoot,
    required this.boot,
    required this.note,
    required this.alertId,
    required this.seq,
  });

  final DateTime at;
  final int sinceBoot;
  final String boot;
  final String note;

  /// The receipt the note belongs to; empty and 0 when it belongs to none.
  final String alertId;
  final int seq;
}

/// The journal, read. Lines that are cut (a killed process) or not understood are counted, never guessed at.
class ReceiptJournal {
  const ReceiptJournal({
    this.receipts = const <Receipt>[],
    this.notes = const <ReceiptNote>[],
    this.unreadable = 0,
    this.lines = 0,
  });

  factory ReceiptJournal.parse(String text) {
    final List<Receipt> receipts = <Receipt>[];
    final List<ReceiptNote> notes = <ReceiptNote>[];
    int unreadable = 0;
    for (final String line in text.split('\n')) {
      if (line.isEmpty) continue;
      if (!line.endsWith(';.')) {
        unreadable++;
        continue;
      }
      final List<String> f = line.split(';');
      if (f[0] == 'N' && f.length == 8) {
        final int? at = int.tryParse(f[1]);
        final int? sinceBoot = int.tryParse(f[2]);
        final int? seq = int.tryParse(f[6]);
        if (at == null || sinceBoot == null || seq == null) {
          unreadable++;
        } else {
          notes.add(
            ReceiptNote(
              at: _ms(at),
              sinceBoot: sinceBoot,
              boot: f[3],
              note: f[4],
              alertId: f[5],
              seq: seq,
            ),
          );
        }
        continue;
      }
      final Receipt? receipt = f[0] == 'R' && f.length == 20
          ? _receipt(f)
          : null;
      if (receipt == null) {
        unreadable++;
      } else {
        receipts.add(receipt);
      }
    }
    return ReceiptJournal(
      receipts: receipts,
      notes: notes,
      unreadable: unreadable,
      lines: countLines(text),
    );
  }

  /// How many lines [text] holds, exactly as `ReceiptLog.countLines` in Kotlin counts them (the two tests pin the
  /// same text): a line is a piece between line ends that closes with `;.`. "Drop the first n lines"
  /// (`AlertPlatform.dropReceipts`) therefore means the same lines on both sides; a cut line is no line.
  static int countLines(String text) =>
      text.split('\n').where((String line) => line.endsWith(';.')).length;

  final List<Receipt> receipts;
  final List<ReceiptNote> notes;

  /// Lines that were cut or are not of a known shape.
  final int unreadable;

  /// The complete lines, readable or not ([countLines]): what `dropReceipts` counts in.
  final int lines;

  static Receipt? _receipt(List<String> f) {
    final int? at = int.tryParse(f[1]);
    final int? sinceBoot = int.tryParse(f[2]);
    final int? seq = int.tryParse(f[6]);
    final int? v2 = int.tryParse(f[15]);
    if (at == null || sinceBoot == null || seq == null || v2 == null) {
      return null;
    }
    for (final int flag in <int>[8, 9, 12, 13, 16]) {
      if (f[flag] != '0' && f[flag] != '1') return null;
    }
    return Receipt(
      receivedAt: _ms(at),
      sinceBoot: sinceBoot,
      boot: f[3],
      event: f[4],
      alertId: f[5],
      seq: seq,
      outcome: f[7],
      shown: f[8] == '1',
      audible: f[9] == '1',
      priority: f[10],
      originalPriority: f[11],
      dnd: f[12] == '1',
      front: f[13] == '1',
      path: f[14],
      v2: v2,
      flutter: f[16] == '1',
      sentAt: _zoned(f[17]),
      source: f[18],
    );
  }

  /// A time with its zone (`Z` or an offset). One without would be read in the phone's own zone: not a time the
  /// server sent.
  static DateTime? _zoned(String text) {
    final DateTime? time = text.isEmpty ? null : DateTime.tryParse(text);
    return time != null && time.isUtc ? time : null;
  }

  static DateTime _ms(int ms) =>
      DateTime.fromMillisecondsSinceEpoch(ms, isUtc: true);
}

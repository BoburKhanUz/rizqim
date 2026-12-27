import 'package:shared_preferences/shared_preferences.dart';

/// Whose phone it is, for the steps that keep the app alive in the background. The sources of the steps are in
/// ALERT_NOTES.md, "Maker guides".
enum Maker {
  xiaomi(4),
  samsung(3),
  oppo(3),
  vivo(3),
  huawei(3),
  tecno(3),
  other(2);

  const Maker(this.steps);

  /// How many texts `onboarding.guide.<name>.<n>` there are.
  final int steps;

  /// By `Build.MANUFACTURER`.
  static Maker of(String manufacturer) {
    final String name = manufacturer.trim().toLowerCase();
    for (final MapEntry<String, Maker> e in _names.entries) {
      if (name.startsWith(e.key)) return e.value;
    }
    return other;
  }

  static const Map<String, Maker> _names = <String, Maker>{
    'xiaomi': xiaomi,
    'redmi': xiaomi,
    'poco': xiaomi,
    'samsung': samsung,
    'oppo': oppo,
    'realme': oppo,
    'vivo': vivo,
    'iqoo': vivo,
    'huawei': huawei,
    'honor': huawei,
    'tecno': tecno,
    'infinix': tecno,
  };
}

/// "Bajardim": kept on this phone only; nothing can check it.
class GuideMemory {
  const GuideMemory();

  static const String _key = 'partner.maker_guide_done';

  Future<bool> read() async {
    try {
      return (await SharedPreferences.getInstance()).getBool(_key) ?? false;
    } on Object {
      return false; // an unreadable store: the steps are shown as not done
    }
  }

  Future<void> write({required bool done}) async {
    try {
      await (await SharedPreferences.getInstance()).setBool(_key, done);
    } on Object {
      // asked again next time
    }
  }
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// "Oshxona cheki chiqmayapti: kassani tekshiring" (docs/POS_SPEC.md 2.8): ofitsiant yuborgan taomning markasini 2 daqiqadan beri
/// hech bir kassa chiqarmayapti. Bir qator, bosilmaydi; marka chiqsa yoki kassir yopsa o'zi yo'qoladi. Har daqiqada
/// so'raladi; javob bo'lmasa ko'rinmaydi.
class KitchenSilenceStrip extends StatefulWidget {
  const KitchenSilenceStrip({
    super.key,
    required this.kitchen,
    this.every = const Duration(minutes: 1),
  });

  final KitchenTicketRepository kitchen;
  final Duration every;

  @override
  State<KitchenSilenceStrip> createState() => _KitchenSilenceStripState();
}

class _KitchenSilenceStripState extends State<KitchenSilenceStrip> {
  late final Timer _timer;
  bool _silent = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(widget.every, (_) => unawaited(_ask()));
    unawaited(_ask());
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  Future<void> _ask() async {
    final bool silent = await widget.kitchen.silent();
    if (mounted && silent != _silent) setState(() => _silent = silent);
  }

  @override
  Widget build(BuildContext context) {
    if (!_silent) return const SizedBox.shrink();
    final RzColors c = context.rz;
    return Semantics(
      liveRegion: true,
      child: Material(
        color: Color.alphaBlend(c.warningSoft, c.surface),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Row(
            children: <Widget>[
              Icon(Icons.print_disabled_outlined, color: c.warningSoftFg),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Oshxona cheki chiqmayapti: kassani tekshiring',
                  style: RzType.body.copyWith(color: c.warningSoftFg),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:rizqim_api/rizqim_api.dart';

import 'kds_type.dart';
import 'line_marks.dart';

/// The number staff call the order by: the queue number ("№17") if there is one, else the code ("#P105").
String ticketNumber(KitchenTicket t) =>
    t.queueNumber != null ? '№${t.queueNumber}' : t.code;

/// The table or room of a hall order: "Stol 7", "Xona 3"; `null` when there is none.
String? ticketTable(KitchenTicket t) {
  final String? table = t.tableRef?.trim();
  if (table == null || table.isEmpty) return null;
  // Xona, tapchan va nomli joy o'z nomi bilan, raqam bo'lsa "Stol 7"
  return TablePlate.text(table);
}

/// "O'CHIRILDI" in the place of the clock: a cancelled order must not look like a late one.
class VoidedHeadline extends StatelessWidget {
  const VoidedHeadline({
    super.key,
    required this.color,
    this.style = KdsType.timer,
    this.iconSize = 26,
  });

  final Color color;
  final TextStyle style;
  final double iconSize;

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.centerRight,
    child: FittedBox(
      fit: BoxFit.scaleDown,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          Icon(Icons.block_rounded, color: color, size: iconSize),
          const SizedBox(width: 6),
          Text(VoidBadge.label, style: style.copyWith(color: color)),
        ],
      ),
    ),
  );
}

/// Head row of a cancelled order. [title] (the number or the place) takes the width it needs, up to two thirds;
/// "O'CHIRILDI" gets the rest and shrinks before the title is cut.
class VoidedHeadRow extends StatelessWidget {
  const VoidedHeadRow({super.key, required this.title, required this.color});

  final Widget title;
  final Color color;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (BuildContext context, BoxConstraints box) => Row(
      children: <Widget>[
        ConstrainedBox(
          constraints: BoxConstraints(maxWidth: box.maxWidth * 2 / 3),
          child: title,
        ),
        const SizedBox(width: 8),
        Expanded(child: VoidedHeadline(color: color)),
      ],
    ),
  );
}

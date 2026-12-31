// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event12.dart';
import 'guests5.dart';
import 'lines50.dart';
import 'orders5.dart';
import 'advances4.dart';
import 'settlement6.dart';
import 'warnings20.dart';
import 'refund_entries2.dart';

part 'data398.g.dart';

@JsonSerializable()
class Data398 {
  const Data398({
    required this.event,
    required this.guests,
    required this.lines,
    required this.packageTotal,
    required this.hallTotal,
    required this.extrasTotal,
    required this.orders,
    required this.total,
    required this.advances,
    required this.due,
    required this.excess,
    required this.settlement,
    required this.warnings,
    required this.refundEntries,
  });

  factory Data398.fromJson(Map<String, Object?> json) =>
      _$Data398FromJson(json);

  final Event12 event;
  final Guests5 guests;
  final List<Lines50> lines;
  @JsonKey(name: 'package_total')
  final String packageTotal;
  @JsonKey(name: 'hall_total')
  final String hallTotal;
  @JsonKey(name: 'extras_total')
  final String extrasTotal;
  final Orders5 orders;
  final String total;
  final Advances4 advances;
  final String due;
  final String excess;
  final Settlement6? settlement;
  final List<Warnings20> warnings;
  @JsonKey(name: 'refund_entries')
  final List<RefundEntries2> refundEntries;

  Map<String, Object?> toJson() => _$Data398ToJson(this);
}

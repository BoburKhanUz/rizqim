// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settlement4.dart';
import 'bill.dart';
import 'excess_short.dart';
import 'refund_entries.dart';

part 'data388.g.dart';

@JsonSerializable()
class Data388 {
  const Data388({
    required this.settlement,
    required this.bill,
    required this.excessShort,
    required this.refundEntries,
  });

  factory Data388.fromJson(Map<String, Object?> json) =>
      _$Data388FromJson(json);

  final Settlement4 settlement;
  final Bill bill;
  @JsonKey(name: 'excess_short')
  final ExcessShort? excessShort;
  @JsonKey(name: 'refund_entries')
  final List<RefundEntries> refundEntries;

  Map<String, Object?> toJson() => _$Data388ToJson(this);
}

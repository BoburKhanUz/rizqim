// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method12.dart';
import 'late_value5.dart';
import 'pending_qr5.dart';

part 'refunds11.g.dart';

@JsonSerializable()
class Refunds11 {
  const Refunds11({
    required this.count,
    required this.amount,
    required this.byMethod,
    this.lateValue,
    this.pendingQr,
  });

  factory Refunds11.fromJson(Map<String, Object?> json) =>
      _$Refunds11FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod12> byMethod;

  /// The name has been replaced because it contains a keyword. Original name: `late`.
  @JsonKey(name: 'late')
  final LateValue5? lateValue;
  @JsonKey(name: 'pending_qr')
  final PendingQr5? pendingQr;

  Map<String, Object?> toJson() => _$Refunds11ToJson(this);
}

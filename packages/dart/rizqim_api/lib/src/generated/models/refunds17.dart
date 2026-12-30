// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method12.dart';
import 'late_value6.dart';
import 'pending_qr5.dart';

part 'refunds17.g.dart';

@JsonSerializable()
class Refunds17 {
  const Refunds17({
    required this.count,
    required this.amount,
    required this.byMethod,
    this.lateValue,
    this.pendingQr,
  });

  factory Refunds17.fromJson(Map<String, Object?> json) =>
      _$Refunds17FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod12> byMethod;

  /// The name has been replaced because it contains a keyword. Original name: `late`.
  @JsonKey(name: 'late')
  final LateValue6? lateValue;
  @JsonKey(name: 'pending_qr')
  final PendingQr5? pendingQr;

  Map<String, Object?> toJson() => _$Refunds17ToJson(this);
}

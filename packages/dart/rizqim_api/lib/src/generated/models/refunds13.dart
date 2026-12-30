// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method8.dart';
import 'late_value4.dart';
import 'pending_qr3.dart';

part 'refunds13.g.dart';

@JsonSerializable()
class Refunds13 {
  const Refunds13({
    required this.count,
    required this.amount,
    required this.byMethod,
    this.lateValue,
    this.pendingQr,
  });

  factory Refunds13.fromJson(Map<String, Object?> json) =>
      _$Refunds13FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod8> byMethod;

  /// The name has been replaced because it contains a keyword. Original name: `late`.
  @JsonKey(name: 'late')
  final LateValue4? lateValue;
  @JsonKey(name: 'pending_qr')
  final PendingQr3? pendingQr;

  Map<String, Object?> toJson() => _$Refunds13ToJson(this);
}

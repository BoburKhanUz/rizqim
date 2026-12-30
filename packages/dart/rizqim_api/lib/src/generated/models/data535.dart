// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_status.dart';
import 'reasons.dart';
import 'refund_route.dart';
import 'refunds18.dart';

part 'data535.g.dart';

@JsonSerializable()
class Data535 {
  const Data535({
    required this.status,
    required this.allowed,
    required this.reasons,
    required this.paidAmount,
    required this.refund,
    required this.refunds,
    required this.text,
    required this.holdRequired,
  });

  factory Data535.fromJson(Map<String, Object?> json) =>
      _$Data535FromJson(json);

  final OrderStatus status;
  final bool allowed;
  final List<Reasons> reasons;
  @JsonKey(name: 'paid_amount')
  final String paidAmount;
  final RefundRoute refund;
  final List<Refunds18> refunds;
  final String text;
  @JsonKey(name: 'hold_required')
  final bool holdRequired;

  Map<String, Object?> toJson() => _$Data535ToJson(this);
}

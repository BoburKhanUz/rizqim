// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows5.g.dart';

@JsonSerializable()
class Rows5 {
  const Rows5({
    required this.paymentUuid,
    required this.kind,
    required this.tender,
    required this.amount,
    required this.retain,
    required this.refund,
    required this.refundPath,
  });

  factory Rows5.fromJson(Map<String, Object?> json) => _$Rows5FromJson(json);

  @JsonKey(name: 'payment_uuid')
  final String paymentUuid;
  final String kind;
  final String? tender;
  final String amount;
  final String retain;
  final String refund;
  @JsonKey(name: 'refund_path')
  final String? refundPath;

  Map<String, Object?> toJson() => _$Rows5ToJson(this);
}

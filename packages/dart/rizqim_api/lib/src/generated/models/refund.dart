// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refund.g.dart';

@JsonSerializable()
class Refund {
  const Refund({
    required this.uuid,
    required this.amount,
    required this.method,
    required this.reason,
    required this.shiftUuid,
    required this.createdAt,
  });

  factory Refund.fromJson(Map<String, Object?> json) => _$RefundFromJson(json);

  final String uuid;
  final String amount;
  final String method;
  final String reason;
  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$RefundToJson(this);
}

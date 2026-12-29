// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data77.g.dart';

@JsonSerializable()
class Data77 {
  const Data77({
    required this.orderUuid,
    required this.orderNumber,
    required this.status,
    required this.paymentUrl,
    required this.paymentExpiresAt,
  });

  factory Data77.fromJson(Map<String, Object?> json) => _$Data77FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  @JsonKey(name: 'order_number')
  final String? orderNumber;
  final String status;
  @JsonKey(name: 'payment_url')
  final String? paymentUrl;

  /// Audit au4 F2: until when an online order waits for its payment (ISO 8601; null otherwise)
  @JsonKey(name: 'payment_expires_at')
  final String? paymentExpiresAt;

  Map<String, Object?> toJson() => _$Data77ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data15.g.dart';

@JsonSerializable()
class Data15 {
  const Data15({
    required this.state,
    this.orderUuid,
    this.orderNumber,
    this.status,
    this.paymentUrl,
    this.paymentExpiresAt,
  });

  factory Data15.fromJson(Map<String, Object?> json) => _$Data15FromJson(json);

  final String state;
  @JsonKey(name: 'order_uuid')
  final String? orderUuid;
  @JsonKey(name: 'order_number')
  final String? orderNumber;
  final String? status;
  @JsonKey(name: 'payment_url')
  final String? paymentUrl;
  @JsonKey(name: 'payment_expires_at')
  final String? paymentExpiresAt;

  Map<String, Object?> toJson() => _$Data15ToJson(this);
}

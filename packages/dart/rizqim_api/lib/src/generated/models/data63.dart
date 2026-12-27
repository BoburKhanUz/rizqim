// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data63.g.dart';

@JsonSerializable()
class Data63 {
  const Data63({
    required this.paymentUrl,
    required this.paymentMethod,
    required this.expiresAt,
  });

  factory Data63.fromJson(Map<String, Object?> json) => _$Data63FromJson(json);

  @JsonKey(name: 'payment_url')
  final String paymentUrl;
  @JsonKey(name: 'payment_method')
  final String paymentMethod;
  @JsonKey(name: 'expires_at')
  final String? expiresAt;

  Map<String, Object?> toJson() => _$Data63ToJson(this);
}

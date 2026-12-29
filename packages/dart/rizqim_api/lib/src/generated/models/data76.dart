// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data76.g.dart';

@JsonSerializable()
class Data76 {
  const Data76({
    required this.paymentUrl,
    required this.paymentMethod,
    required this.expiresAt,
  });

  factory Data76.fromJson(Map<String, Object?> json) => _$Data76FromJson(json);

  @JsonKey(name: 'payment_url')
  final String paymentUrl;
  @JsonKey(name: 'payment_method')
  final String paymentMethod;
  @JsonKey(name: 'expires_at')
  final String? expiresAt;

  Map<String, Object?> toJson() => _$Data76ToJson(this);
}

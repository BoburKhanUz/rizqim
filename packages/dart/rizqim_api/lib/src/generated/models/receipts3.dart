// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'receipts3.g.dart';

@JsonSerializable()
class Receipts3 {
  const Receipts3({
    required this.uuid,
    required this.type,
    required this.status,
    required this.provider,
    required this.url,
    required this.issuedAt,
  });

  factory Receipts3.fromJson(Map<String, Object?> json) =>
      _$Receipts3FromJson(json);

  final String? uuid;
  final String type;
  final String status;
  final String? provider;
  final String? url;
  @JsonKey(name: 'issued_at')
  final String? issuedAt;

  Map<String, Object?> toJson() => _$Receipts3ToJson(this);
}

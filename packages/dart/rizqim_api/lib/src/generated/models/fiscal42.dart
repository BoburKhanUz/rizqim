// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt23.dart';

part 'fiscal42.g.dart';

@JsonSerializable()
class Fiscal42 {
  const Fiscal42({
    required this.status,
    required this.receiptUuid,
    required this.error,
    required this.receipt,
  });

  factory Fiscal42.fromJson(Map<String, Object?> json) =>
      _$Fiscal42FromJson(json);

  final String? status;
  @JsonKey(name: 'receipt_uuid')
  final String? receiptUuid;
  final String? error;
  final Receipt23? receipt;

  Map<String, Object?> toJson() => _$Fiscal42ToJson(this);
}

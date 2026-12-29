// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt21.dart';

part 'fiscal40.g.dart';

@JsonSerializable()
class Fiscal40 {
  const Fiscal40({
    required this.status,
    required this.receiptUuid,
    required this.error,
    required this.receipt,
  });

  factory Fiscal40.fromJson(Map<String, Object?> json) =>
      _$Fiscal40FromJson(json);

  final String? status;
  @JsonKey(name: 'receipt_uuid')
  final String? receiptUuid;
  final String? error;
  final Receipt21? receipt;

  Map<String, Object?> toJson() => _$Fiscal40ToJson(this);
}

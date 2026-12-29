// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'bill7.g.dart';

@JsonSerializable()
class Bill7 {
  const Bill7({
    required this.uuid,
    required this.number,
    required this.status,
    required this.total,
    required this.paid,
    required this.due,
    required this.fiscalStatus,
    required this.fiscalReceiptUuid,
  });

  factory Bill7.fromJson(Map<String, Object?> json) => _$Bill7FromJson(json);

  final String uuid;
  final int number;
  final String status;
  final String total;
  final String paid;
  final String due;
  @JsonKey(name: 'fiscal_status')
  final String? fiscalStatus;
  @JsonKey(name: 'fiscal_receipt_uuid')
  final String? fiscalReceiptUuid;

  Map<String, Object?> toJson() => _$Bill7ToJson(this);
}

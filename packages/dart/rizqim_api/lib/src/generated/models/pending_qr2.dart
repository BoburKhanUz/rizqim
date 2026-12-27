// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pending_qr2.g.dart';

@JsonSerializable()
class PendingQr2 {
  const PendingQr2({required this.count, required this.amount});

  factory PendingQr2.fromJson(Map<String, Object?> json) =>
      _$PendingQr2FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$PendingQr2ToJson(this);
}

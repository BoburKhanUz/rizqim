// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pending_qr4.g.dart';

@JsonSerializable()
class PendingQr4 {
  const PendingQr4({required this.count, required this.amount});

  factory PendingQr4.fromJson(Map<String, Object?> json) =>
      _$PendingQr4FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$PendingQr4ToJson(this);
}

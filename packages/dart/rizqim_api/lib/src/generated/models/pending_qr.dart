// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pending_qr.g.dart';

@JsonSerializable()
class PendingQr {
  const PendingQr({required this.count, required this.amount});

  factory PendingQr.fromJson(Map<String, Object?> json) =>
      _$PendingQrFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$PendingQrToJson(this);
}

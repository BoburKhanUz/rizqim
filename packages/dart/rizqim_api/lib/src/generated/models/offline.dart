// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'offline.g.dart';

@JsonSerializable()
class Offline {
  const Offline({required this.count, required this.amount});

  factory Offline.fromJson(Map<String, Object?> json) =>
      _$OfflineFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$OfflineToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipts.dart';
import 'writeoffs.dart';

part 'after_count.g.dart';

@JsonSerializable()
class AfterCount {
  const AfterCount({required this.receipts, required this.writeoffs});

  factory AfterCount.fromJson(Map<String, Object?> json) =>
      _$AfterCountFromJson(json);

  final List<Receipts> receipts;
  final List<Writeoffs> writeoffs;

  Map<String, Object?> toJson() => _$AfterCountToJson(this);
}

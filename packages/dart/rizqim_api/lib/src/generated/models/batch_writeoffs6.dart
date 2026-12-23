// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items69.dart';

part 'batch_writeoffs6.g.dart';

@JsonSerializable()
class BatchWriteoffs6 {
  const BatchWriteoffs6({required this.count, required this.items});

  factory BatchWriteoffs6.fromJson(Map<String, Object?> json) =>
      _$BatchWriteoffs6FromJson(json);

  final int count;
  final List<Items69> items;

  Map<String, Object?> toJson() => _$BatchWriteoffs6ToJson(this);
}

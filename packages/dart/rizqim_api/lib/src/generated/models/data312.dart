// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count.dart';

part 'data312.g.dart';

@JsonSerializable()
class Data312 {
  const Data312({required this.replayed, required this.count});

  factory Data312.fromJson(Map<String, Object?> json) =>
      _$Data312FromJson(json);

  final bool replayed;
  final Count count;

  Map<String, Object?> toJson() => _$Data312ToJson(this);
}

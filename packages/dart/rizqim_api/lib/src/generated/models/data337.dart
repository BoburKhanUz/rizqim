// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count.dart';

part 'data337.g.dart';

@JsonSerializable()
class Data337 {
  const Data337({required this.replayed, required this.count});

  factory Data337.fromJson(Map<String, Object?> json) =>
      _$Data337FromJson(json);

  final bool replayed;
  final Count count;

  Map<String, Object?> toJson() => _$Data337ToJson(this);
}

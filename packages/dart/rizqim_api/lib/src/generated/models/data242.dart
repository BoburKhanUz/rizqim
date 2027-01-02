// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sets.dart';

part 'data242.g.dart';

@JsonSerializable()
class Data242 {
  const Data242({required this.sets});

  factory Data242.fromJson(Map<String, Object?> json) =>
      _$Data242FromJson(json);

  final List<Sets> sets;

  Map<String, Object?> toJson() => _$Data242ToJson(this);
}

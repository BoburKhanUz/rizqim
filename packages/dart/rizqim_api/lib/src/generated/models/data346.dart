// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'events2.dart';

part 'data346.g.dart';

@JsonSerializable()
class Data346 {
  const Data346({required this.events});

  factory Data346.fromJson(Map<String, Object?> json) =>
      _$Data346FromJson(json);

  final List<Events2> events;

  Map<String, Object?> toJson() => _$Data346ToJson(this);
}

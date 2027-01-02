// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'events11.dart';

part 'data402.g.dart';

@JsonSerializable()
class Data402 {
  const Data402({required this.events});

  factory Data402.fromJson(Map<String, Object?> json) =>
      _$Data402FromJson(json);

  final List<Events11> events;

  Map<String, Object?> toJson() => _$Data402ToJson(this);
}

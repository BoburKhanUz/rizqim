// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data231.g.dart';

@JsonSerializable()
class Data231 {
  const Data231({required this.halls});

  factory Data231.fromJson(Map<String, Object?> json) =>
      _$Data231FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data231ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'warnings22.dart';

part 'data365.g.dart';

@JsonSerializable()
class Data365 {
  const Data365({required this.warnings});

  factory Data365.fromJson(Map<String, Object?> json) =>
      _$Data365FromJson(json);

  final List<Warnings22> warnings;

  Map<String, Object?> toJson() => _$Data365ToJson(this);
}

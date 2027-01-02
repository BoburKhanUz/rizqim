// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count3.dart';

part 'data365.g.dart';

@JsonSerializable()
class Data365 {
  const Data365({required this.count});

  factory Data365.fromJson(Map<String, Object?> json) =>
      _$Data365FromJson(json);

  final Count3 count;

  Map<String, Object?> toJson() => _$Data365ToJson(this);
}

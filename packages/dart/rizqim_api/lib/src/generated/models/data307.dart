// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count5.dart';

part 'data307.g.dart';

@JsonSerializable()
class Data307 {
  const Data307({required this.already, required this.count});

  factory Data307.fromJson(Map<String, Object?> json) =>
      _$Data307FromJson(json);

  final bool already;
  final Count5 count;

  Map<String, Object?> toJson() => _$Data307ToJson(this);
}

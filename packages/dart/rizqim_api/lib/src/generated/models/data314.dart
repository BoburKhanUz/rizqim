// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count3.dart';

part 'data314.g.dart';

@JsonSerializable()
class Data314 {
  const Data314({required this.count});

  factory Data314.fromJson(Map<String, Object?> json) =>
      _$Data314FromJson(json);

  final Count3 count;

  Map<String, Object?> toJson() => _$Data314ToJson(this);
}

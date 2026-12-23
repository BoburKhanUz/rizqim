// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count8.dart';

part 'data269.g.dart';

@JsonSerializable()
class Data269 {
  const Data269({required this.count});

  factory Data269.fromJson(Map<String, Object?> json) =>
      _$Data269FromJson(json);

  final Count8 count;

  Map<String, Object?> toJson() => _$Data269ToJson(this);
}

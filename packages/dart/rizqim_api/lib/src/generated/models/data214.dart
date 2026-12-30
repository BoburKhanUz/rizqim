// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sets.dart';

part 'data214.g.dart';

@JsonSerializable()
class Data214 {
  const Data214({required this.sets});

  factory Data214.fromJson(Map<String, Object?> json) =>
      _$Data214FromJson(json);

  final List<Sets> sets;

  Map<String, Object?> toJson() => _$Data214ToJson(this);
}

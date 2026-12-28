// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sets.dart';

part 'data199.g.dart';

@JsonSerializable()
class Data199 {
  const Data199({required this.sets});

  factory Data199.fromJson(Map<String, Object?> json) =>
      _$Data199FromJson(json);

  final List<Sets> sets;

  Map<String, Object?> toJson() => _$Data199ToJson(this);
}

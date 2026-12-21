// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'extras.dart';

part 'data143.g.dart';

@JsonSerializable()
class Data143 {
  const Data143({required this.extras});

  factory Data143.fromJson(Map<String, Object?> json) =>
      _$Data143FromJson(json);

  final List<Extras> extras;

  Map<String, Object?> toJson() => _$Data143ToJson(this);
}

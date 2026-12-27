// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data183.g.dart';

@JsonSerializable()
class Data183 {
  const Data183({required this.halls});

  factory Data183.fromJson(Map<String, Object?> json) =>
      _$Data183FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data183ToJson(this);
}

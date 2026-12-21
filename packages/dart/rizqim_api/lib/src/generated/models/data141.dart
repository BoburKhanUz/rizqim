// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data141.g.dart';

@JsonSerializable()
class Data141 {
  const Data141({required this.halls});

  factory Data141.fromJson(Map<String, Object?> json) =>
      _$Data141FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data141ToJson(this);
}

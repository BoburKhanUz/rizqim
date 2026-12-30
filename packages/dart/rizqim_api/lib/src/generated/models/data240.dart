// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data240.g.dart';

@JsonSerializable()
class Data240 {
  const Data240({required this.halls});

  factory Data240.fromJson(Map<String, Object?> json) =>
      _$Data240FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data240ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data216.g.dart';

@JsonSerializable()
class Data216 {
  const Data216({required this.halls});

  factory Data216.fromJson(Map<String, Object?> json) =>
      _$Data216FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data216ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'halls.dart';

part 'data227.g.dart';

@JsonSerializable()
class Data227 {
  const Data227({required this.halls});

  factory Data227.fromJson(Map<String, Object?> json) =>
      _$Data227FromJson(json);

  final List<Halls> halls;

  Map<String, Object?> toJson() => _$Data227ToJson(this);
}

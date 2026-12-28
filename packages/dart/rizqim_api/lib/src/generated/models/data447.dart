// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data447.g.dart';

@JsonSerializable()
class Data447 {
  const Data447({required this.releases});

  factory Data447.fromJson(Map<String, Object?> json) =>
      _$Data447FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data447ToJson(this);
}

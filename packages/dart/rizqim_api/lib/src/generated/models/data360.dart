// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data360.g.dart';

@JsonSerializable()
class Data360 {
  const Data360({required this.releases});

  factory Data360.fromJson(Map<String, Object?> json) =>
      _$Data360FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data360ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data505.g.dart';

@JsonSerializable()
class Data505 {
  const Data505({required this.releases});

  factory Data505.fromJson(Map<String, Object?> json) =>
      _$Data505FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data505ToJson(this);
}

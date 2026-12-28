// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'targets.dart';

part 'data135.g.dart';

@JsonSerializable()
class Data135 {
  const Data135({required this.targets});

  factory Data135.fromJson(Map<String, Object?> json) =>
      _$Data135FromJson(json);

  final List<Targets> targets;

  Map<String, Object?> toJson() => _$Data135ToJson(this);
}

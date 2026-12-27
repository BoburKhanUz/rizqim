// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packages.dart';

part 'data208.g.dart';

@JsonSerializable()
class Data208 {
  const Data208({required this.packages});

  factory Data208.fromJson(Map<String, Object?> json) =>
      _$Data208FromJson(json);

  final List<Packages> packages;

  Map<String, Object?> toJson() => _$Data208ToJson(this);
}

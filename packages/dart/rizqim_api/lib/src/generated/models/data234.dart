// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packages.dart';

part 'data234.g.dart';

@JsonSerializable()
class Data234 {
  const Data234({required this.packages});

  factory Data234.fromJson(Map<String, Object?> json) =>
      _$Data234FromJson(json);

  final List<Packages> packages;

  Map<String, Object?> toJson() => _$Data234ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branches9.dart';

part 'data487.g.dart';

@JsonSerializable()
class Data487 {
  const Data487({required this.silent, required this.branches});

  factory Data487.fromJson(Map<String, Object?> json) =>
      _$Data487FromJson(json);

  final bool silent;
  final List<Branches9> branches;

  Map<String, Object?> toJson() => _$Data487ToJson(this);
}

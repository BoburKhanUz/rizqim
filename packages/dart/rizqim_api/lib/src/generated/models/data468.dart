// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branches9.dart';

part 'data468.g.dart';

@JsonSerializable()
class Data468 {
  const Data468({required this.silent, required this.branches});

  factory Data468.fromJson(Map<String, Object?> json) =>
      _$Data468FromJson(json);

  final bool silent;
  final List<Branches9> branches;

  Map<String, Object?> toJson() => _$Data468ToJson(this);
}

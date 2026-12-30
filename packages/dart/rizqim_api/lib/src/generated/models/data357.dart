// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries4.dart';

part 'data357.g.dart';

@JsonSerializable()
class Data357 {
  const Data357({required this.branchId, required this.entries});

  factory Data357.fromJson(Map<String, Object?> json) =>
      _$Data357FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Entries4> entries;

  Map<String, Object?> toJson() => _$Data357ToJson(this);
}

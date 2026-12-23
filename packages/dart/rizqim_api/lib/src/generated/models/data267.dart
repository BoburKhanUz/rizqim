// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries2.dart';

part 'data267.g.dart';

@JsonSerializable()
class Data267 {
  const Data267({required this.branchId, required this.entries});

  factory Data267.fromJson(Map<String, Object?> json) =>
      _$Data267FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Entries2> entries;

  Map<String, Object?> toJson() => _$Data267ToJson(this);
}

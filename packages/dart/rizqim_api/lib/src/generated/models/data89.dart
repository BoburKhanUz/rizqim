// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'batches3.dart';

part 'data89.g.dart';

@JsonSerializable()
class Data89 {
  const Data89({required this.branchId, required this.batches});

  factory Data89.fromJson(Map<String, Object?> json) => _$Data89FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Batches3> batches;

  Map<String, Object?> toJson() => _$Data89ToJson(this);
}

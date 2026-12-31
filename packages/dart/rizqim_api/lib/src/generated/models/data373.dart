// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries4.dart';

part 'data373.g.dart';

@JsonSerializable()
class Data373 {
  const Data373({required this.branchId, required this.entries});

  factory Data373.fromJson(Map<String, Object?> json) =>
      _$Data373FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Entries4> entries;

  Map<String, Object?> toJson() => _$Data373ToJson(this);
}

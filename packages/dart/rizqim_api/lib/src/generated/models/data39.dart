// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'write_offs.dart';

part 'data39.g.dart';

@JsonSerializable()
class Data39 {
  const Data39({
    required this.branchId,
    required this.from,
    required this.to,
    required this.reasons,
    required this.writeOffs,
  });

  factory Data39.fromJson(Map<String, Object?> json) => _$Data39FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final List<dynamic> reasons;
  @JsonKey(name: 'write_offs')
  final List<WriteOffs> writeOffs;

  Map<String, Object?> toJson() => _$Data39ToJson(this);
}

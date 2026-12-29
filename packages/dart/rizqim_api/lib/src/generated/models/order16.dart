// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'order16.g.dart';

@JsonSerializable()
class Order16 {
  const Order16({
    required this.uuid,
    required this.localNumber,
    required this.shortCode,
    required this.tableRef,
    required this.status,
  });

  factory Order16.fromJson(Map<String, Object?> json) =>
      _$Order16FromJson(json);

  final String uuid;
  @JsonKey(name: 'local_number')
  final String? localNumber;
  @JsonKey(name: 'short_code')
  final String? shortCode;
  @JsonKey(name: 'table_ref')
  final String? tableRef;
  final String status;

  Map<String, Object?> toJson() => _$Order16ToJson(this);
}

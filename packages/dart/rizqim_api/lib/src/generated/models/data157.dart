// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data157.g.dart';

@JsonSerializable()
class Data157 {
  const Data157({required this.branchId, required this.productIds});

  factory Data157.fromJson(Map<String, Object?> json) =>
      _$Data157FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'product_ids')
  final List<dynamic> productIds;

  Map<String, Object?> toJson() => _$Data157ToJson(this);
}

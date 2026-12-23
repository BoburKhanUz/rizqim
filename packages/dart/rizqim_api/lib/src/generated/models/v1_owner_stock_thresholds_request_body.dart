// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items11.dart';

part 'v1_owner_stock_thresholds_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockThresholdsRequestBody {
  const V1OwnerStockThresholdsRequestBody({required this.items, this.branchId});

  factory V1OwnerStockThresholdsRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockThresholdsRequestBodyFromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<Items11> items;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockThresholdsRequestBodyToJson(this);
}

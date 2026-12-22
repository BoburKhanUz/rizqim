// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices4.dart';

part 'v1_owner_costing_menu_what_if_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingMenuWhatIfRequestBody {
  const V1OwnerCostingMenuWhatIfRequestBody({required this.prices});

  factory V1OwnerCostingMenuWhatIfRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingMenuWhatIfRequestBodyFromJson(json);

  final List<Prices4> prices;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingMenuWhatIfRequestBodyToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_kitchen_tickets_request_id_claim_request_body.g.dart';

@JsonSerializable()
class V1PosKitchenTicketsRequestIdClaimRequestBody {
  const V1PosKitchenTicketsRequestIdClaimRequestBody({this.takeOver});

  factory V1PosKitchenTicketsRequestIdClaimRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosKitchenTicketsRequestIdClaimRequestBodyFromJson(json);

  @JsonKey(name: 'take_over')
  final bool? takeOver;

  Map<String, Object?> toJson() =>
      _$V1PosKitchenTicketsRequestIdClaimRequestBodyToJson(this);
}

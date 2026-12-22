// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data114.dart';

part 'get_v1_owner_fiscal_ofd_marketplace_response.g.dart';

@JsonSerializable()
class GetV1OwnerFiscalOfdMarketplaceResponse {
  const GetV1OwnerFiscalOfdMarketplaceResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerFiscalOfdMarketplaceResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerFiscalOfdMarketplaceResponseFromJson(json);

  final bool success;
  final String message;
  final Data114 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerFiscalOfdMarketplaceResponseToJson(this);
}

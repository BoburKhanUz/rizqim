// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'shipping_address.g.dart';

@JsonSerializable()
class ShippingAddress {
  const ShippingAddress({
    this.address,
    this.latitude,
    this.longitude,
    this.apartment,
    this.floor,
  });

  factory ShippingAddress.fromJson(Map<String, Object?> json) =>
      _$ShippingAddressFromJson(json);

  final String? address;
  final num? latitude;
  final num? longitude;
  final String? apartment;
  final String? floor;

  Map<String, Object?> toJson() => _$ShippingAddressToJson(this);
}

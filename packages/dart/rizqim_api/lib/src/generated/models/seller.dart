// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'seller.g.dart';

@JsonSerializable()
class Seller {
  const Seller({
    required this.legalName,
    required this.tin,
    required this.legalAddress,
    required this.phone,
    required this.complaintContact,
  });

  factory Seller.fromJson(Map<String, Object?> json) => _$SellerFromJson(json);

  @JsonKey(name: 'legal_name')
  final String? legalName;
  final String? tin;
  @JsonKey(name: 'legal_address')
  final String? legalAddress;
  final String? phone;
  @JsonKey(name: 'complaint_contact')
  final String? complaintContact;

  Map<String, Object?> toJson() => _$SellerToJson(this);
}

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'seller.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Seller _$SellerFromJson(Map<String, dynamic> json) => Seller(
  legalName: json['legal_name'] as String?,
  tin: json['tin'] as String?,
  legalAddress: json['legal_address'] as String?,
  phone: json['phone'] as String?,
  complaintContact: json['complaint_contact'] as String?,
);

Map<String, dynamic> _$SellerToJson(Seller instance) => <String, dynamic>{
  'legal_name': instance.legalName,
  'tin': instance.tin,
  'legal_address': instance.legalAddress,
  'phone': instance.phone,
  'complaint_contact': instance.complaintContact,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'local.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Local _$LocalFromJson(Map<String, dynamic> json) => Local(
  fiscalEnabled: json['fiscal_enabled'] as bool,
  komitentIdKind: json['komitent_id_kind'] as String?,
  komitentId: json['komitent_id'] as String?,
  productsMissingMxik: (json['products_missing_mxik'] as num).toInt(),
  productsMissingPackage: (json['products_missing_package'] as num).toInt(),
  productsMissingPackageSample:
      (json['products_missing_package_sample'] as List<dynamic>)
          .map(
            (e) => ProductsMissingPackageSample.fromJson(
              e as Map<String, dynamic>,
            ),
          )
          .toList(),
  chargesMissingMxik: (json['charges_missing_mxik'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  chargesMissingPackage: (json['charges_missing_package'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$LocalToJson(Local instance) => <String, dynamic>{
  'fiscal_enabled': instance.fiscalEnabled,
  'komitent_id_kind': instance.komitentIdKind,
  'komitent_id': instance.komitentId,
  'products_missing_mxik': instance.productsMissingMxik,
  'products_missing_package': instance.productsMissingPackage,
  'products_missing_package_sample': instance.productsMissingPackageSample,
  'charges_missing_mxik': instance.chargesMissingMxik,
  'charges_missing_package': instance.chargesMissingPackage,
};
